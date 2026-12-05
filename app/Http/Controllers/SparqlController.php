<?php

// OpenRiC Workspace - the public SPARQL endpoint over the published RiC-O and the graph explorer on it (roadmap phase
// 16e, ADR 0023): /sparql forwards a query, and only a query (SELECT, ASK, CONSTRUCT or DESCRIBE), to the Workspace's
// Fuseki dataset, within a time limit, CORS-open; /sparnatural/config.ttl is Sparnatural's configuration made from the
// OpenRiC shapes and the relation types; /api/ric/v1/sparql is the same endpoint where the SPARQL Access profile puts it, with
// its dataset description at /api/ric/v1/sparql/info; /discover/explore is Sparnatural (sparna-git/Sparnatural 14.0.0, LGPL-3.0),
// the visual query builder FranceArchives and the Archives nationales use over RiC-O, so a visitor explores the graph
// without writing SPARQL. The store holds only what is published, so nothing here shows a draft.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use App\Federation\SparnaturalConfig;
use App\Federation\TripleStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class SparqlController extends Controller
{
    /** What may be asked: a query form, after any PREFIX and BASE declarations; never an update. */
    private const QUERY = '/^\s*(?:(?:PREFIX\s+[A-Za-z0-9_.-]*:\s*<[^>]*>|BASE\s+<[^>]*>)\s*)*(SELECT|ASK|CONSTRUCT|DESCRIBE)\b/i';

    private const UPDATE = '/\b(INSERT|DELETE|LOAD|CLEAR|CREATE|DROP|COPY|MOVE|ADD)\s+(DATA|WHERE|GRAPH|SILENT|DEFAULT|NAMED|ALL|\{|<)/i';

    /**
     * A query that chooses its graphs itself: the keywords FROM, FROM NAMED or GRAPH. Read on the query with its IRIs,
     * strings and comments taken out, and never as a variable (?from, $graph) or in a prefixed name (ex:from, graph:x):
     * a variable named ?from once sent a query to the empty default graph instead of the union, and it answered nothing.
     */
    private const NAMES_GRAPHS = '/(?<![?$:\w-])(FROM|GRAPH)(?![\w:-])/i';

    /**
     * A query that asks another endpoint: SERVICE, which would have the triple store fetch any address the query names,
     * inside this network too (adversarial tests, after the external audit of 8 November 2026). Read as NAMES_GRAPHS is.
     */
    private const CALLS_OUT = '/(?<![?$:\w-])SERVICE(?![\w:-])/i';

    public function query(Request $request): Response
    {
        if (! TripleStore::configured()) {
            return response(__('No SPARQL endpoint is set up on this installation.'), 503, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $query = (string) ($request->input('query') ?? '');
        if ($query === '' || ! preg_match(self::QUERY, $query) || preg_match(self::UPDATE, $query)) {
            return response(__('Send a SPARQL query (SELECT, ASK, CONSTRUCT or DESCRIBE) as the query parameter; this endpoint answers queries only.'), 400, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        if (self::callsOut($query)) {
            return response(__('This endpoint answers from its own data only; a query with SERVICE, which asks another endpoint, is not run.'), 400, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $accept = (string) $request->header('Accept', 'application/sparql-results+json');
        $timeout = (int) config('workspace.sparql.timeout_seconds');
        try {
            $answer = Http::timeout($timeout + 5)->withHeaders(['Accept' => $accept])->asForm()
                ->post(TripleStore::dataset().'/query', ['query' => $query, 'timeout' => $timeout * 1000,
                    // Each entity is a named graph of its own (TripleStore), so a query that names no graph is asked of all of
                    // them together, Jena's union graph; the dataset's own default graph is empty. A query with FROM or GRAPH
                    // keeps the graphs it names.
                    ...(self::namesGraphs($query) ? [] : ['default-graph-uri' => TripleStore::UNION_GRAPH])]);
        } catch (Throwable) {
            return response(__('The SPARQL endpoint did not answer in time.'), 504, ['Content-Type' => 'text/plain; charset=utf-8']);
        }

        return response($answer->body(), $answer->status(), ['Content-Type' => $answer->header('Content-Type') ?: 'application/sparql-results+json',
            'Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'public, max-age=60']);
    }

    /** Whether the query names its graphs itself (FROM or GRAPH as keywords), not counting IRIs, strings and comments. */
    public static function namesGraphs(string $query): bool
    {
        return (bool) preg_match(self::NAMES_GRAPHS, self::bare($query));
    }

    public static function callsOut(string $query): bool
    {
        return (bool) preg_match(self::CALLS_OUT, self::bare($query));
    }

    /** The query with its IRIs, strings and comments taken out, so a keyword inside one of them is not read as one. */
    private static function bare(string $query): string
    {
        return preg_replace(['/<[^<>\s"]*>/', '/"(?:[^"\\\\]|\\\\.)*"/s', "/'(?:[^'\\\\]|\\\\.)*'/s", '/#[^\n]*/'], ' ', $query) ?? $query;
    }

    /**
     * The dataset description of the SPARQL Access profile (spec 4.3): a void:Dataset naming the endpoint, its triple count
     * (counted at most every ten minutes) and the vocabularies the published RiC-O uses. No licence is stated: each
     * institution's records carry their own (audit of 4 December 2026).
     */
    public function info(Request $request): Response
    {
        if (! TripleStore::configured()) {
            return response(__('No SPARQL endpoint is set up on this installation.'), 503, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        $endpoint = route('api.sparql');
        $triples = Cache::remember('sparql-info-triples', now()->addMinutes(10), function (): ?int {
            try {
                $answer = Http::timeout(30)->withHeaders(['Accept' => 'application/sparql-results+json'])->asForm()
                    ->post(TripleStore::dataset().'/query', ['query' => 'SELECT (COUNT(*) AS ?n) WHERE { ?s ?p ?o }', 'default-graph-uri' => TripleStore::UNION_GRAPH]);

                return $answer->successful() ? (int) ($answer->json('results.bindings.0.n.value') ?? 0) : null;
            } catch (Throwable) {
                return null;
            }
        });
        $institution = $request->attributes->get('institution');

        return response()->json(array_filter([
            '@context' => ['void' => 'http://rdfs.org/ns/void#', 'dcterms' => 'http://purl.org/dc/terms/', 'rico' => 'https://www.ica.org/standards/RiC/ontology#',
                'openricx' => 'https://openric.org/ns/ext/v1#', 'skos' => 'http://www.w3.org/2004/02/skos/core#'],
            '@id' => $endpoint,
            '@type' => 'void:Dataset',
            'dcterms:title' => trim(($institution?->name ?? config('app.name')).' '.__('RiC-O dataset')),
            'void:sparqlEndpoint' => ['@id' => $endpoint],
            'void:triples' => $triples,
            'void:vocabulary' => [['@id' => 'https://www.ica.org/standards/RiC/ontology#'], ['@id' => 'https://openric.org/ns/ext/v1#'], ['@id' => 'http://www.w3.org/2004/02/skos/core#']],
        ], fn ($v) => $v !== null), 200, ['Content-Type' => 'application/ld+json', 'Access-Control-Allow-Origin' => '*', 'Cache-Control' => 'public, max-age=600']);
    }

    public function config(): Response
    {
        return response(app(SparnaturalConfig::class)->turtle(), 200, ['Content-Type' => 'text/turtle; charset=utf-8', 'Access-Control-Allow-Origin' => '*']);
    }

    public function explore(Request $request): View
    {
        return view('discover.explore', ['institution' => $request->attributes->get('institution'), 'configured' => TripleStore::configured(),
            'kinds' => SparnaturalConfig::kinds(), 'examples' => TripleStore::configured() ? app(SparnaturalConfig::class)->examples() : []]);
    }
}
