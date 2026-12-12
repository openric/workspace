<?php

// OpenRiC Workspace - export units of description: EAD 2002, EAD3, CSV, Dublin Core and MODS.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Exporting is reading: a unit and the units inside it that the account may
// read. Published values only, unless the account may see drafts and asks
// for them (App\Exchange\ExportView).

namespace App\Http\Controllers;

use App\Api\JsonLd;
use App\Description\Bcp47;
use App\Description\EacCpf;
use App\Description\RecordService;
use App\Exchange\DescriptionCsv;
use App\Exchange\DublinCore;
use App\Exchange\EacF;
use App\Exchange\Ead;
use App\Exchange\ExportLoss;
use App\Exchange\ExportView;
use App\Exchange\Mets;
use App\Exchange\Mods;
use App\Exchange\Premis;
use App\Http\Controllers\Api\DiscoveryController;
use App\Models\Activity;
use App\Models\Agent;
use App\Models\RecordResource;
use App\Models\Repository;
use App\Relations\EntityKinds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    /** format => [name, what it holds, file extension, content type] */
    public const FORMATS = [
        'ead' => ['EAD 2002', 'The finding aid: this unit and every unit inside it.', 'xml', 'application/xml'],
        'ead3' => ['EAD3', 'The finding aid: this unit and every unit inside it.', 'xml', 'application/xml'],
        'csv' => ['CSV', 'This unit and every unit inside it, one row each, in AtoM\'s ISAD(G) columns.', 'csv', 'text/csv'],
        'dc' => ['Dublin Core', 'This unit alone, as simple Dublin Core (oai_dc).', 'xml', 'application/xml'],
        'mods' => ['MODS 3.8', 'This unit alone.', 'xml', 'application/xml'],
        'premis' => ['PREMIS 3.0', 'This unit\'s preservation metadata: its instantiations, their files with SHA-256 and PRONOM format, and every event done to them.', 'xml', 'application/xml'],
        'mets' => ['METS 1.12', 'This unit and every unit inside it, each described in Dublin Core, with the files you may receive and their SHA-256.', 'xml', 'application/xml'],
    ];

    public function __construct(private RecordService $records, private ExportLoss $loss) {}

    public function form(Request $request, RecordResource $record): View
    {
        $this->own($request, $record);
        $record->load('descriptionValues', 'names');

        $view = $this->view($request, $record);
        $losses = collect(self::FORMATS)->map(fn ($f, $format) => app(ExportLoss::class)->of($this->content($request, $record, $format, $view), $record, $view))->all();

        return view('records.export', ['record' => $record, 'formats' => self::FORMATS, 'losses' => $losses, 'languages' => $record->languages(),
            'original' => $record->originalLanguage('title'), 'mayDrafts' => $request->user()->may('view-draft', 'description', $record)]);
    }

    public function download(Request $request, RecordResource $record, string $format): Response
    {
        $this->own($request, $record);
        abort_unless(isset(self::FORMATS[$format]), 404);
        $content = $this->content($request, $record, $format, $this->view($request, $record));
        [, , $extension, $type] = self::FORMATS[$format];
        $name = trim(preg_replace('/[^A-Za-z0-9-]+/', '-', (string) ($record->referenceCode() ?? $record->id)), '-');

        return response($content, 200, [
            'Content-Type' => "$type; charset=UTF-8",
            'Content-Disposition' => 'attachment; filename="'.$format.'-'.$name.'.'.$extension.'"',
        ]);
    }

    /**
     * What each format, and RiC-O, leaves out of the unit, as JSON (roadmap phase 23b; the design review's machine-
     * readable loss report): by format, each value, name, identifier, date or relation not in the export.
     */
    public function loss(Request $request, RecordResource $record): JsonResponse
    {
        $this->own($request, $record);
        $view = $this->view($request, $record);
        $loss = app(ExportLoss::class);
        $formats = collect(array_keys(self::FORMATS))->mapWithKeys(fn ($format) => [$format => $loss->of($this->content($request, $record, $format, $view), $record, $view)])->all();
        $formats['ric-o'] = $loss->of(json_encode((new JsonLd($view))->dump($record->loadMissing(DiscoveryController::RECORD_WITH)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), $record, $view);

        return response()->json(['record' => $record->iri, 'language' => $view->language, 'left_out' => $formats], 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private function content(Request $request, RecordResource $record, string $format, ExportView $view): string
    {
        return match ($format) {
            'ead', 'ead3' => app(Ead::class)->export($record, $view, $format === 'ead3'),
            'csv' => app(DescriptionCsv::class)->export([$record->loadMissing(RecordService::DESCRIBED),
                ...array_column(RecordService::flatten($this->records->hierarchy($record, $request->user()), $record->id), 0)], $view, $request->query('rows') === 'every-language'),
            'dc' => app(DublinCore::class)->export($record->loadMissing(RecordService::DESCRIBED), $view),
            'mods' => app(Mods::class)->export($record->loadMissing(RecordService::DESCRIBED), $view),
            'premis' => app(Premis::class)->export($record, $view),
            'mets' => app(Mets::class)->export($record->loadMissing(RecordService::DESCRIBED), $this->records->hierarchy($record, $request->user()), $view),
        };
    }

    /** Every unit of description of the institution the account may read, or of one repository, as CSV. */
    public function everything(Request $request): View|Response
    {
        $user = $request->user();
        $repositories = Repository::where('institution_id', $user->institution_id)->whereNull('deleted_at')->with('names.nameType', 'descriptionValues.element')->get();
        if (! $request->has('download')) {
            return view('records.export-all', ['repositories' => $repositories, 'mayDrafts' => $user->mayAnywhere('view-draft', 'description')]);
        }
        $repository = $request->query('repository') ? ($repositories->firstWhere('id', $request->query('repository')) ?? abort(404)) : null;
        $tops = RecordResource::where('institution_id', $user->institution_id)->whereNull('deleted_at')->whereNull('parent_id')
            ->when($repository, fn ($q) => $q->where('repository_id', $repository->id))
            ->with(RecordService::DESCRIBED)->orderBy('position')->orderBy('id')->get()
            ->filter(fn (RecordResource $r) => EntityKinds::readable($user, $r));
        $units = [];
        foreach ($tops as $top) {
            $units = [...$units, $top, ...array_column(RecordService::flatten($this->records->hierarchy($top, $user), $top->id), 0)];
        }
        // Drafts only when the account may see the drafts of every unit in the file.
        $view = new ExportView($user, $request->boolean('drafts') && $units !== [] && collect($units)->every(fn ($u) => $user->may('view-draft', 'description', $u)), $this->language($request));

        $csv = app(DescriptionCsv::class)->export($units, $view, $request->query('rows') === 'every-language');
        // What the file leaves out, one row for each value of each unit (roadmap phase 23), in place of the file itself.
        $leftOut = $request->boolean('left-out');

        return response($leftOut ? ExportLoss::csv(app(ExportLoss::class)->ofEach($csv, $units, $view)) : $csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="archival-descriptions-'.($leftOut ? 'left-out-' : '').now()->format('Y-m-d').'.csv"',
        ]);
    }

    /**
     * Every authority record the account may read as EAC-CPF, or every activity as EAC-F, one file each in a ZIP that
     * the import takes back (roadmap phase 11a).
     */
    public function contexts(Request $request, string $format): BinaryFileResponse
    {
        $user = $request->user();
        abort_unless($user->mayAnywhere('read', 'authority'), 403);
        [$class, $exporter, $usable] = $format === 'eac-cpf' ? [Agent::class, app(EacCpf::class), fn (Agent $a) => EacCpf::exportable($a)]
            : [Activity::class, app(EacF::class), fn () => true];
        $path = tempnam(sys_get_temp_dir(), 'eac');
        $lost = [];
        $view = new ExportView($user, true);
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $class::where('institution_id', $user->institution_id)->whereNull('deleted_at')
            ->when($class === Agent::class, fn ($q) => $q->whereNull('merged_into_id'))->orderBy('id')
            ->chunk(200, function ($entities) use ($zip, $exporter, $usable, $user, $format, $view, &$lost) {
                foreach ($entities as $entity) {
                    if ($usable($entity) && $user->may('read', 'authority', $entity)) {
                        $zip->addFromString($format.'-'.$entity->id.'.xml', $xml = $exporter->export($entity));
                        $lost = [...$lost, ...$this->loss->ofEach($xml, [$entity], $view)];
                    }
                }
            });
        // What the files leave out, beside them (roadmap phase 23).
        $zip->numFiles > 0 ? $zip->addFromString('left-out.csv', ExportLoss::csv($lost)) : $zip->addFromString('README.txt', 'Nothing to export.');
        $zip->close();

        return response()->download($path, ($format === 'eac-cpf' ? 'authority-records' : 'activities').'-'.$format.'-'.now()->format('Y-m-d').'.zip',
            ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    /** Drafts only when asked for and the account may see the drafts of every unit the export holds. */
    private function view(Request $request, RecordResource $record): ExportView
    {
        $user = $request->user();
        $drafts = $request->boolean('drafts') && $user->may('view-draft', 'description', $record)
            && collect(RecordService::flatten($this->records->hierarchy($record, $user), $record->id))->every(fn ($row) => $user->may('view-draft', 'description', $row[0]));

        return new ExportView($user, $drafts, $this->language($request) ?? $record->originalLanguage('title'));
    }

    private function language(Request $request): ?string
    {
        $language = $request->query('language');
        abort_if($language !== null && $language !== '' && ! Bcp47::valid((string) $language), 404);

        return $language ?: null;
    }

    /** Another institution's unit does not exist here (404); without read, 403 (ADR 0005). */
    private function own(Request $request, RecordResource $record): void
    {
        abort_unless($record->institution_id === $request->user()->institution_id && $record->deleted_at === null, 404);
        abort_unless($request->user()->may('read', 'description', $record), 403);
        // Withheld by an embargo, its classification or a community protocol: not there, as on its own page.
        abort_unless(EntityKinds::readable($request->user(), $record), 404);
    }
}
