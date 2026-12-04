<?php

// OpenRiC Workspace - where the files of digital instantiations are kept, and how they come in (WS-007).
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// A file is taken in once: its SHA-256 is computed and, when the uploader
// gives the checksum they expect, compared with it; its type is read from its
// content, not its name; it is scanned for viruses when a scanner is
// configured; and it is kept in the OCFL storage root (roadmap phase 15b, ADR 0022), outside
// the web root, so the only way to it is through the Workspace: an instantiation's files
// in its own object (FileStore::into), any other file in an object of its own. Copies for
// viewing (a reference image and a thumbnail) are made from images and from
// the first page of a PDF, without the master's embedded metadata. A glTF
// binary (GLB) 3D model is its own reference copy, shown in a 3D viewer.

namespace App\Files;

use App\Files\Ocfl\StorageRoot;
use App\Support\LimitedProcess;
use finfo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class FileStore
{
    /** Longest side, in pixels, of each copy made from a master. */
    public const COPIES = ['reference' => 1600, 'thumbnail' => 300];

    /** A 3D model in glTF binary form, the one 3D format the Workspace shows. */
    public const MODEL = 'model/gltf-binary';

    /** Largest GLB, in MB, given a reference copy for viewing in the page. */
    public const MODEL_REFERENCE_MEGABYTES = 25;

    public function root(): string
    {
        return rtrim(config('workspace.object_store') ?: storage_path('app/objects'), '/');
    }

    /**
     * Take a received file in, as its institution's master.
     *
     * @return array{sha256: string, size_bytes: int, mime_type: string, storage_path: string, width: ?int, height: ?int, scanned_with: ?string, scanned_at: ?\DateTimeInterface}
     */
    public function ingest(string $institutionId, string $path, ?string $expectedSha256 = null, ?string $logical = null): array
    {
        $size = filesize($path);
        $limit = config('workspace.max_upload_megabytes') * 1024 * 1024;
        if ($size === false || $size > $limit) {
            throw new InvalidArgumentException('the file is larger than the '.config('workspace.max_upload_megabytes').' MB a file may be');
        }
        $sha = hash_file('sha256', $path);
        $expected = $expectedSha256 === null ? '' : strtolower(trim($expectedSha256));
        if ($expected !== '' && ! preg_match('/^[0-9a-f]{64}$/', $expected)) {
            throw new InvalidArgumentException(__('a SHA-256 checksum is 64 hexadecimal digits'));
        }
        if ($expected !== '' && $expected !== $sha) {
            throw new InvalidArgumentException(__('the file\'s SHA-256 is :sha, not the :expected you gave: it was changed or damaged on the way, so it was not kept', ['sha' => $sha, 'expected' => $expected]));
        }
        $scanner = $this->scan($path);

        return [...$this->keep($institutionId, $path, $sha, $logical), 'sha256' => $sha, 'size_bytes' => (int) $size, 'mime_type' => $this->type($path), ...$this->dimensions($path),
            'scanned_with' => $scanner, 'scanned_at' => $scanner ? now() : null];
    }

    /**
     * The reference copy and thumbnail of an image or a PDF, each kept like a master; none for other kinds of file.
     * The reference copy of an image carries the watermark given (Watermark::configFor); a master never does, nor a thumbnail.
     *
     * @return array<string, array> use => what ingest() returns
     */
    /** ImageMagick's coders for the image types the server has sniffed, so ImageMagick reads it as that and guesses nothing. */
    private const CODERS = ['image/jpeg' => 'jpeg', 'image/png' => 'png', 'image/gif' => 'gif', 'image/tiff' => 'tiff', 'image/webp' => 'webp',
        'image/bmp' => 'bmp', 'image/x-ms-bmp' => 'bmp', 'image/jp2' => 'jp2', 'image/heic' => 'heic', 'image/heif' => 'heic', 'image/avif' => 'avif',
        'image/x-portable-pixmap' => 'ppm', 'image/x-portable-graymap' => 'pgm', 'image/x-portable-bitmap' => 'pbm', 'image/x-tga' => 'tga'];

    /** The coder prefix for a type, as in png:file; none for a type not listed, which the policy above still holds to. */
    public static function coder(string $mime): string
    {
        return isset(self::CODERS[$mime]) ? self::CODERS[$mime].':' : '';
    }

    public function copies(string $institutionId, string $masterPath, string $mime, ?array $watermark = null, ?string $name = null): array
    {
        // A 3D model other than a GLB, or any model where Blender can render its thumbnail (roadmap phase 21).
        $models = app(Models3d::class);
        $format = $models->format($masterPath, $name, $mime);
        if ($format !== null && $format !== 'splat' && ($format !== 'glb' || $models->blender() !== null)) {
            return $this->modelCopies($institutionId, $masterPath, $format);
        }
        if ($mime === self::MODEL) {
            // ponytail: a browser needs the whole model to show it, so the reference copy of a GLB is the master itself,
            // kept once under the same checksum; a reduced copy needs a mesh simplifier (gltf-transform) on the server.
            // A model larger than this limit gets no copy: it stays a download for those who may read masters.
            $size = (int) filesize($masterPath);
            if ($size > self::MODEL_REFERENCE_MEGABYTES * 1024 * 1024) {
                return [];
            }
            $sha = hash_file('sha256', $masterPath);

            return ['reference' => [...$this->keep($institutionId, $masterPath, $sha, 'files/reference/model.glb'), 'sha256' => $sha, 'size_bytes' => $size, 'mime_type' => $mime,
                'width' => null, 'height' => null, 'scanned_with' => null, 'scanned_at' => null]];
        }
        if (MediaDuration::timed($mime)) {
            return $this->mediaCopies($institutionId, $masterPath, $mime);
        }
        // SVG is a document that can name other files and addresses, so it is never rasterised here: it is kept and
        // sent as a download, sandboxed (FileResponse), with no image copies (adversarial tests, 8 November 2026 audit).
        if ((! str_starts_with($mime, 'image/') && $mime !== 'application/pdf') || $mime === 'image/svg+xml') {
            return [];
        }
        $page = null;
        try {
            $source = $masterPath;
            if ($mime === 'application/pdf') {
                // The first page, as an image; ImageMagick's own PDF reading is often switched off by its policy.
                $page = tempnam(sys_get_temp_dir(), 'wsp');
                $process = LimitedProcess::make('pdftoppm', ['pdftoppm', '-png', '-r', '110', '-f', '1', '-l', '1', '-singlefile', $masterPath, $page]);
                $process->setTimeout(60)->run();
                if (! $process->isSuccessful()) {
                    return [];
                }
                $source = $page.'.png';
            }
            $copies = [];
            foreach (self::COPIES as $use => $side) {
                // ImageMagick runs in its own process, held to a memory and time limit, so a file that makes it
                // crash or run away (a damaged TIFF can) costs only the copies, never the request or import.
                $temp = tempnam(sys_get_temp_dir(), 'wsc');
                $process = LimitedProcess::make('imagemagick', ['convert', '-limit', 'memory', '512MiB', '-limit', 'map', '1GiB', '-limit', 'time', '120',
                    self::coder($page !== null ? 'image/png' : $mime).$source.'[0]', '-auto-orient', '-background', 'white', '-flatten', '-thumbnail', "{$side}x{$side}>", '-strip', '-quality', '85', 'jpeg:'.$temp]);
                $process->setTimeout(150)->run();
                if (! $process->isSuccessful() || filesize($temp) === 0) {
                    @unlink($temp);
                    throw new RuntimeException('ImageMagick could not read it: '.trim(mb_substr($process->getErrorOutput() ?: 'exit '.$process->getExitCode(), 0, 300)));
                }
                if ($use === 'reference' && $watermark !== null && str_starts_with($mime, 'image/')) {
                    app(Watermark::class)->apply($temp, $watermark);
                }
                $sha = hash_file('sha256', $temp);
                $copies[$use] = [...$this->keep($institutionId, $temp, $sha, "files/$use/$use.jpg"), 'sha256' => $sha, 'size_bytes' => (int) filesize($temp), 'mime_type' => 'image/jpeg',
                    ...$this->dimensions($temp), 'scanned_with' => null, 'scanned_at' => null];
                unlink($temp);
            }

            return $copies;
        } catch (Throwable $e) {
            // A master the copies cannot be made from is still kept; it is only not shown as an image.
            Log::warning('no copies made of a file', ['mime' => $mime, 'error' => $e->getMessage()]);

            return [];
        } finally {
            if ($page !== null) {
                @unlink($page);
                @unlink($page.'.png');
            }
        }
    }

    /**
     * The copies of a sound or video for viewing, as Heratio's MediaDerivativeService makes them (Dr Johan Pieterse,
     * 3 November 2026: "make like images"): a sound's reference copy an MP3 at 128 kbit/s and its thumbnail its waveform;
     * a video's reference copy an H.264 MP4 at 480 lines with AAC sound, and its thumbnail a frame from it. ffmpeg runs in
     * its own process with a time limit, so a file it cannot read costs only the copies.
     */
    private function mediaCopies(string $institutionId, string $masterPath, string $mime): array
    {
        $video = str_starts_with($mime, 'video/');
        $make = [
            'reference' => [$video ? 'video/mp4' : 'audio/mpeg', $video
                ? ['-vf', 'scale=-2:min(480\\,ih)', '-c:v', 'libx264', '-preset', 'fast', '-crf', '23', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', '-f', 'mp4']
                : ['-vn', '-codec:a', 'libmp3lame', '-b:a', '128k', '-f', 'mp3']],
            'thumbnail' => [$video ? 'image/jpeg' : 'image/png', $video
                ? ['-vf', 'thumbnail,scale='.self::COPIES['thumbnail'].':-2', '-frames:v', '1', '-q:v', '3', '-f', 'image2']
                : ['-filter_complex', 'showwavespic=s='.self::COPIES['thumbnail'].'x60:colors=#555555', '-frames:v', '1', '-f', 'image2']],
        ];
        $copies = [];
        foreach ($make as $use => [$type, $arguments]) {
            $temp = tempnam(sys_get_temp_dir(), 'wsm');
            $process = LimitedProcess::make('ffmpeg', ['ffmpeg', '-y', '-v', 'error', '-i', $masterPath, ...$arguments, $temp]);
            $process->setTimeout(3600)->run();
            if (! $process->isSuccessful() || filesize($temp) === 0) {
                @unlink($temp);
                Log::warning('no copy made of a sound or video', ['use' => $use, 'mime' => $mime, 'error' => mb_substr($process->getErrorOutput(), 0, 300)]);

                continue;
            }
            $sha = hash_file('sha256', $temp);
            $copies[$use] = [...$this->keep($institutionId, $temp, $sha, "files/$use/$use.".self::extension($type)), 'sha256' => $sha, 'size_bytes' => (int) filesize($temp), 'mime_type' => $type,
                ...($use === 'thumbnail' ? $this->dimensions($temp) : ['width' => null, 'height' => null, 'duration_seconds' => app(MediaDuration::class)->read($temp)]),
                'scanned_with' => null, 'scanned_at' => null];
            unlink($temp);
        }

        return $copies;
    }

    /**
     * Keep a file the Workspace made itself (an information package, roadmap phase 15d) in the OCFL object into() names,
     * under $logical: not held to the upload limit, and not scanned, as nothing came in.
     *
     * @return array{storage_path: string, sha256: string, size_bytes: int}
     */
    public function keepMade(string $institutionId, string $path, string $logical): array
    {
        $sha = hash_file('sha256', $path);

        return [...$this->keep($institutionId, $path, $sha, $logical), 'sha256' => $sha, 'size_bytes' => (int) filesize($path)];
    }

    public function path(string $storagePath): string
    {
        return $this->root().'/'.$storagePath;
    }

    /** Is the kept file still what was received: its size and SHA-256 unchanged? */
    public function intact(string $storagePath, int $size, string $sha256): bool
    {
        $path = $this->path($storagePath);

        return is_file($path) && filesize($path) === $size && hash_file('sha256', $path) === $sha256;
    }

    /**
     * The same store, keeping what it keeps next in the OCFL object given (an instantiation's, by its IRI), each file under
     * the logical path its caller gives, or under $logical.
     */
    public function into(string $objectId, ?string $logical = null): static
    {
        $store = clone $this;
        [$store->object, $store->logical] = [$objectId, $logical];

        return $store;
    }

    private ?string $object = null;

    private ?string $logical = null;

    public function ocfl(): StorageRoot
    {
        return new StorageRoot($this->root());
    }

    /**
     * @return array{storage_path: string} the file kept as a new version of its OCFL object: the object given by into(), or
     *                                     else one of its own named by the institution and the file's checksum
     */
    /**
     * A 3D model's copies (roadmap phase 21): its GLB as the reference copy, a GLB kept as it is and any other format
     * written as one by Blender, no larger than MODEL_REFERENCE_MEGABYTES; and a thumbnail Blender renders from it.
     * A model Blender cannot read keeps no copies and stays a download.
     */
    private function modelCopies(string $institutionId, string $masterPath, string $format): array
    {
        $models = app(Models3d::class);
        $glb = $thumbnail = null;
        try {
            $glb = $models->glb($masterPath, $format);
            if ($glb === null) {
                return [];
            }
            $copies = [];
            $size = (int) filesize($glb);
            if ($size <= self::MODEL_REFERENCE_MEGABYTES * 1024 * 1024) {
                $sha = hash_file('sha256', $glb);
                $copies['reference'] = [...$this->keep($institutionId, $glb, $sha, 'files/reference/model.glb'), 'sha256' => $sha, 'size_bytes' => $size, 'mime_type' => self::MODEL,
                    'width' => null, 'height' => null, 'scanned_with' => null, 'scanned_at' => null];
            }
            if ($thumbnail = $models->thumbnail($glb, self::COPIES['thumbnail'])) {
                $sha = hash_file('sha256', $thumbnail);
                $copies['thumbnail'] = [...$this->keep($institutionId, $thumbnail, $sha, 'files/thumbnail/thumbnail.png'), 'sha256' => $sha, 'size_bytes' => (int) filesize($thumbnail),
                    'mime_type' => 'image/png', ...$this->dimensions($thumbnail), 'scanned_with' => null, 'scanned_at' => null];
            }

            return $copies;
        } catch (Throwable $e) {
            Log::warning('no copies made of a 3D model', ['format' => $format, 'error' => $e->getMessage()]);

            return [];
        } finally {
            $glb && @unlink($glb);
            $thumbnail && @unlink($thumbnail);
        }
    }

    private function keep(string $institutionId, string $path, string $sha, ?string $logical = null): array
    {
        $object = $this->object ?? rtrim((string) DB::table('institutions')->where('id', $institutionId)->value('base_iri'), '/').'/file/'.$sha;
        $name = $logical ?? $this->logical ?? 'file';
        $user = auth()->user();
        try {
            $written = $this->ocfl()->commit($object, [$name => $path], [], 'Kept by the OpenRiC Workspace', $user?->name, $user ? 'mailto:'.$user->email : null);
        } catch (InvalidArgumentException $e) {
            throw new RuntimeException('the file could not be kept: '.$e->getMessage());
        }

        return ['storage_path' => $written[$name]];
    }

    /** The extension a copy of this type is named with. */
    private static function extension(string $mime): string
    {
        return ['audio/mpeg' => 'mp3', 'video/mp4' => 'mp4', 'image/png' => 'png', 'image/jpeg' => 'jpg'][$mime] ?? 'bin';
    }

    private function type(string $path): string
    {
        return (new finfo(FILEINFO_MIME_TYPE))->file($path) ?: 'application/octet-stream';
    }

    /**
     * The width and height a file's header gives, or null where it gives none a real image could have:
     * a damaged header can claim billions of pixels.
     *
     * @return array{width: ?int, height: ?int}
     */
    private function dimensions(string $path): array
    {
        $size = @getimagesize($path);
        $plausible = fn ($n) => is_int($n) && $n > 0 && $n <= 1_000_000 ? $n : null;

        return ['width' => $plausible($size[0] ?? null), 'height' => $plausible($size[1] ?? null)];
    }

    /** The scanner that passed the file, or null when none is configured; a virus, or a scanner that cannot answer, refuses it. */
    private function scan(string $path): ?string
    {
        $scanner = (string) config('workspace.virus_scanner');
        if ($scanner === '') {
            return null;
        }
        $process = LimitedProcess::make('clamav', [$scanner, '--no-summary', '--fdpass', $path]);
        $process->setTimeout(120)->run();
        if ($process->getExitCode() === 2) {
            // Under php-fpm on the demonstration host the daemon is handed something that is "not a regular file" for
            // every --fdpass (10 November 2026), so the file's bytes are streamed to it instead.
            // ponytail: clamd streams at most its StreamMaxLength (25 MB on Ubuntu), so a larger file is refused there.
            $process = LimitedProcess::make('clamav', [$scanner, '--no-summary', '--stream', $path]);
            $process->setTimeout(120)->run();
        }
        if ($process->getExitCode() === 1) {
            throw new InvalidArgumentException('the virus scanner found '.trim(preg_replace(['/^.*?: /', '/\s+FOUND$/'], '', trim($process->getOutput()))).', so the file was not kept');
        }
        if ($process->getExitCode() !== 0) {
            throw new RuntimeException('the virus scanner could not check the file, so it was not kept; try again, or ask the administrator to look at '.$scanner);
        }

        return $scanner;
    }
}
