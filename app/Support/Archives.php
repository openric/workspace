<?php

// OpenRiC Workspace - what an archive the Workspace opens may hold (roadmap R1 hardening, after the external
// production-readiness assessment of 7 November 2026): an import ZIP, a BagIt package, an Archivematica DIP or a deposit
// is counted from its own listing before anything is read out of it, and refused when its files together, uncompressed,
// or their number pass config workspace.archive_limits, so a small file that unpacks to fill the disk is turned away;
// and refused when it holds a symbolic or hard link, which could reach a file outside the folder it is unpacked into.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Support;

use Illuminate\Support\Number;
use InvalidArgumentException;
use RuntimeException;
use ZipArchive;

class Archives
{
    /** An open ZIP: its central directory gives each entry's uncompressed size. */
    public static function zip(ZipArchive $zip): void
    {
        $bytes = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $bytes += (int) ($zip->statIndex($i)['size'] ?? 0);
            // A symbolic link made on Unix: its mode is in the top half of the external attributes.
            if ($zip->getExternalAttributesIndex($i, $system, $attributes) && $system === ZipArchive::OPSYS_UNIX && (($attributes >> 16) & 0170000) === 0120000) {
                self::link((string) $zip->getNameIndex($i));
            }
        }
        self::within($bytes, $zip->numFiles);
    }

    /** A tar or 7z file, from tar's verbose listing or 7z's technical one. */
    public static function file(string $archive, string $format): void
    {
        $process = LimitedProcess::make($format, $format === '7z' ? ['7z', 'l', '-slt', $archive] : ['tar', '-tvf', $archive]);
        $process->setTimeout(600)->run();
        $process->isSuccessful() || throw new RuntimeException(__('The package file cannot be opened.'));
        $lines = array_filter(explode("\n", $process->getOutput()));
        if ($format === '7z') {
            $sizes = array_map(fn ($l) => (int) substr($l, 7), preg_grep('/^Size = \d+$/', $lines) ?: []);
            $entries = count(preg_grep('/^Path = /', $lines) ?: []) - 1; // the first Path is the archive itself
            // A link: 7-Zip names its target, or gives a Unix mode that starts with l.
            foreach ($lines as $line) {
                if (preg_match('/^Symbolic Link = .+/', $line) || preg_match('/^Attributes = .*\bl[rwxsStT-]{9}/', $line)) {
                    self::link(trim(substr($line, strpos($line, '=') + 1)));
                }
            }
        } else {
            // GNU tar: permissions, owner/group, size, date, time, name; l is a symbolic link and h a hard link.
            foreach ($lines as $line) {
                if ($line[0] === 'l' || $line[0] === 'h') {
                    self::link((string) (preg_split('/\s+/', trim($line), 6)[5] ?? ''));
                }
            }
            $sizes = array_map(fn ($l) => (int) (preg_split('/\s+/', trim($l))[2] ?? 0), $lines);
            $entries = count($lines);
        }
        self::within(array_sum($sizes), max(0, $entries));
    }

    /**
     * After unpacking, nothing in the folder may be a link: a second check, for an archive kind whose listing hides one.
     * A link could point a later read, or a later write, at a file outside the folder (adversarial tests, after the
     * external audit of 8 November 2026).
     */
    public static function noLinks(string $folder): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::SELF_FIRST) as $path => $file) {
            if (is_link($path)) {
                self::link(substr($path, strlen(rtrim($folder, '/')) + 1));
            }
        }
    }

    private static function link(string $name): never
    {
        throw new InvalidArgumentException(__('The archive holds a link (:name); an archive with links is not taken.', ['name' => mb_substr($name, 0, 200)]));
    }

    private static function within(int $bytes, int $entries): void
    {
        $max = (int) config('workspace.archive_limits.max_bytes');
        $count = (int) config('workspace.archive_limits.max_entries');
        if ($entries > $count) {
            throw new InvalidArgumentException(__('The archive holds :count files; no more than :max are taken.', ['count' => number_format($entries), 'max' => number_format($count)]));
        }
        if ($bytes > $max) {
            throw new InvalidArgumentException(__('The archive unpacks to :size; no more than :max are taken.', ['size' => Number::fileSize($bytes, 1), 'max' => Number::fileSize($max, 1)]));
        }
    }
}
