<?php

// OpenRiC Workspace - the published RiC-O in a triple store, queried and explored, and ResourceSync (roadmap phase 16e):
// the sync puts each published entity as its own named graph and never a draft, drops what is deprecated, and in full
// what is no longer published; the endpoint forwards a query and refuses an update; Sparnatural's configuration is
// Turtle with an entity for each RiC-O class and the links between them; and ResourceSync lists what is published, what
// changed since a moment, and what was withdrawn.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Federation\SparnaturalConfig;
use App\Federation\TripleStore;
use App\Http\Controllers\SparqlController;
use App\Models\Deprecation;
use App\Models\Institution;
use App\Models\User;
use App\Search\SearchIndex;
use App\Vocabulary\SkosImporter;
use EasyRdf\Graph;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SparqlAndResourceSyncTest extends TestCase
{
    use RefreshDatabase;

    private const LEVEL = 'https://workspace.openric.org/vocab/level-of-description/';

    private Institution $institution;

    private User $admin;

    /** @var list<array{string, string}> what the triple store was sent: method and graph */
    private array $sent = [];

    /** The graphs the triple store says it holds. */
    private array $held = [];

    /** @var list<array{string, string, string}> the links the triple store says it holds: class, property and class in RiC-O */
    private array $linked = [];

    /** @var array<string, string> what the triple store holds: graph to N-Triples */
    private array $stored = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@riverside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        config(['workspace.sparql.url' => 'http://fuseki.test:3030', 'workspace.sparql.dataset' => 'openric-workspace', 'workspace.sparql.user' => 'admin', 'workspace.sparql.password' => 'secret']);
        Http::fake(function (ClientRequest $request) {
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            if (str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/query')) {
                if (str_contains((string) ($request->data()['query'] ?? ''), '?s ?p ?o . ?s a ?a')) {
                    return Http::response(['results' => ['bindings' => array_map(fn ($l) => array_map(fn ($v) => ['type' => 'uri', 'value' => 'https://www.ica.org/standards/RiC/ontology#'.$v],
                        array_combine(['a', 'p', 'b'], $l)), $this->linked)]], 200, ['Content-Type' => 'application/sparql-results+json']);
                }
                if (str_contains((string) ($request->data()['query'] ?? ''), 'COUNT(*) AS ?n')) {
                    return Http::response(['head' => ['vars' => ['n']], 'results' => ['bindings' => [['n' => ['type' => 'literal', 'value' => '4242']]]]], 200,
                        ['Content-Type' => 'application/sparql-results+json']);
                }
                $this->sent[] = ['QUERY', (string) ($request->data()['query'] ?? ''), $request->data()['default-graph-uri'] ?? null];

                return Http::response(['head' => ['vars' => ['g']], 'results' => ['bindings' => array_map(fn ($g) => ['g' => ['type' => 'uri', 'value' => $g]], $this->held)]], 200,
                    ['Content-Type' => 'application/sparql-results+json']);
            }
            $this->assertSame('Basic '.base64_encode('admin:secret'), $request->header('Authorization')[0] ?? null);
            if ($request->method() === 'GET') {
                return isset($this->stored[$query['graph']]) ? Http::response($this->stored[$query['graph']], 200) : Http::response('', 404);
            }
            $this->sent[] = [$request->method(), $query['graph'] ?? '', $request->body()];
            if ($request->method() === 'PUT') {
                $this->stored[$query['graph']] = $request->body();
            }

            return Http::response('', $request->method() === 'PUT' ? 201 : 204);
        });
    }

    public function test_the_store_holds_what_is_published_and_only_that(): void
    {
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $letter = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Letter of 3 May 1902', 'en', null, $holder, 'L1');
        $draft = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'A draft letter', 'en', null, $holder, 'L2');
        foreach ([$holder, $letter] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->admin);
        }
        app(SearchIndex::class)->flush();
        Deprecation::create(['institution_id' => $this->institution->id, 'subject_table' => 'record_resources', 'subject_id' => $draft->id, 'iri' => 'https://riverside.example.org/record/gone',
            'ric_class' => 'rico:Record', 'was_public' => true, 'deprecated_at' => now()]);
        $this->held = [$letter->iri, 'https://riverside.example.org/record/stale'];

        $counts = app(TripleStore::class)->sync($this->institution, true);
        $puts = collect($this->sent)->where(0, 'PUT');
        $this->assertEqualsCanonicalizing([$holder->iri, $letter->iri], $puts->pluck(1)->all(), 'a draft never');
        $this->assertStringContainsString('Letter of 3 May 1902', $puts->firstWhere(1, $letter->iri)[2]);
        $this->assertEqualsCanonicalizing(['https://riverside.example.org/record/gone', 'https://riverside.example.org/record/stale'], collect($this->sent)->where(0, 'DELETE')->pluck(1)->all());
        $this->assertSame(['put' => 2, 'dropped' => 2], $counts);

        // Next time what changed since, a quarter of an hour back, and never a draft.
        $this->sent = [];
        $this->travel(5)->minutes();
        app(RecordService::class)->describe($letter, ['scope-and-content' => 'Names the witness at the marriage.'], 'en');
        app(SearchIndex::class)->flush();
        app(TripleStore::class)->sync($this->institution);
        $this->assertSame([], collect($this->sent)->where(0, 'PUT')->all(), 'a draft value changes nothing public');
        app(PublicationService::class)->apply($letter->fresh(), 'publish', null, false, $this->admin);
        app(SearchIndex::class)->flush();
        app(TripleStore::class)->sync($this->institution);
        $since = collect($this->sent)->where(0, 'PUT')->pluck(1);
        $this->assertContains($letter->iri, $since);
        $this->assertNotContains($draft->iri, $since);
        $this->artisan('workspace:sparql:sync')->expectsOutputToContain('Riverside Archives:')->assertSuccessful();
    }

    public function test_a_full_sync_puts_only_what_the_store_does_not_hold_already(): void
    {
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $letter = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Letter of 3 May 1902', 'en', null, $holder, 'L1');
        foreach ([$holder, $letter] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->admin);
        }
        app(SearchIndex::class)->flush();
        $sync = function (): array {
            $this->sent = [];
            $this->held = array_keys($this->stored);
            $counts = app(TripleStore::class)->sync($this->institution, true);
            $this->assertCount($counts['put'], collect($this->sent)->where(0, 'PUT'));

            return collect($this->sent)->where(0, 'PUT')->pluck(1)->all();
        };
        $this->assertCount(2, $sync());
        $this->assertSame([], $sync(), 'nothing changed: nothing put');

        // Other blank node names and another order say the same.
        $lines = array_reverse(explode("\n", trim(str_replace('_:', '_:x', $this->stored[$letter->iri]))));
        $this->stored[$letter->iri] = implode("\n", $lines)."\n";
        $this->assertSame([], $sync());

        // The store hands text typed xsd:string back plain, which RDF 1.1 makes the same literal: not a change.
        $this->assertStringContainsString('^^<http://www.w3.org/2001/XMLSchema#string>', $this->stored[$letter->iri], 'the test needs typed text');
        $this->stored[$letter->iri] = str_replace('^^<http://www.w3.org/2001/XMLSchema#string>', '', $this->stored[$letter->iri]);
        $this->assertSame([], $sync());

        // A value altered in the store, or a graph lost there, is put right.
        $this->stored[$letter->iri] = str_replace('3 May 1902', '4 May 1902', $this->stored[$letter->iri]);
        $this->assertSame([$letter->iri], $sync());
        $this->assertStringContainsString('3 May 1902', $this->stored[$letter->iri]);
        unset($this->stored[$holder->iri]);
        $this->assertSame([$holder->iri], $sync());
    }

    public function test_the_stores_own_spelling_of_the_same_graph_is_not_a_change(): void
    {
        // As live graphs of 8 December 2026: a place's coordinates, which the store writes back as 48.83424e0 where EasyRdf
        // wrote 4.883424E1, and two dated blank nodes, which the store may number the other way round. Graphs like these
        // were put again every night.
        $iri = 'https://riverside.example.org/place/p1';
        $double = 'http://www.w3.org/2001/XMLSchema#double';
        $doc = ['@context' => ['rico' => 'https://www.ica.org/standards/RiC/ontology#', 'x' => 'https://openric.org/ns/ext/v1#'], '@graph' => [
            ['@id' => $iri, 'rico:latitude' => ['@value' => 48.83424, '@type' => $double], 'rico:longitude' => ['@value' => 2.327559, '@type' => $double]],
            ['@id' => $iri.'#description', 'rico:isAssociatedWithDate' => ['@type' => 'rico:Date', 'rico:normalizedDateValue' => '2026-10-21']],
            ['@id' => 'https://riverside.example.org/relation/r1', 'x:hasDateRangeSet' => ['@type' => 'x:DateRange', 'rico:beginningDate' => '1991-01-01']],
        ]];
        $store = app(TripleStore::class);
        $this->assertTrue($store->put($iri, $doc), 'not held yet: put');
        $held = $this->stored[$iri];
        $this->assertMatchesRegularExpression('/"4\.883424E1"/i', $held, 'the test needs the writer\'s spelling to change');
        preg_match_all('/_:[A-Za-z0-9]+/', $held, $blank);
        $blank = array_values(array_unique($blank[0]));
        $this->assertCount(2, $blank);
        $this->stored[$iri] = strtr(preg_replace(['/"4\.883424E1"/i', '/"2\.327559E0"/i'], ['"48.83424e0"', '"2.327559e0"'], $held), array_combine($blank, array_reverse($blank)));
        $this->assertFalse($store->put($iri, $doc), 'the same graph in the store\'s spelling: not put');

        // A different number or date is still a change.
        $this->stored[$iri] = str_replace('1991-01-01', '1992-01-01', $held);
        $this->assertTrue($store->put($iri, $doc));
        $this->stored[$iri] = preg_replace('/"4\.883424E1"/i', '"48.83425e0"', $held);
        $this->assertTrue($store->put($iri, $doc));
    }

    public function test_the_endpoint_is_also_where_the_sparql_access_profile_puts_it_with_its_dataset_description(): void
    {
        $this->held = ['https://riverside.example.org/record/one'];
        $this->post('/api/ric/v1/sparql', ['query' => 'SELECT ?g WHERE { GRAPH ?g { ?s ?p ?o } }'])
            ->assertOk()->assertJsonPath('results.bindings.0.g.value', 'https://riverside.example.org/record/one');
        $this->get('/api/ric/v1/sparql?query='.rawurlencode('ASK { ?s ?p ?o }'))->assertOk();
        $this->post('/api/ric/v1/sparql', ['query' => 'DELETE WHERE { ?s ?p ?o }'])->assertStatus(400);
        $this->get('/api/ric/v1/sparql?query='.rawurlencode('SELECT * WHERE { SERVICE <http://127.0.0.1:1/> { ?s ?p ?o } }'))->assertStatus(400);

        $info = $this->get('/api/ric/v1/sparql/info')->assertOk()->assertHeader('Content-Type', 'application/ld+json')->json();
        $this->assertSame('void:Dataset', $info['@type']);
        $this->assertSame(route('api.sparql'), $info['@id']);
        $this->assertSame(route('api.sparql'), $info['void:sparqlEndpoint']['@id']);
        $this->assertSame(4242, $info['void:triples']);
        $this->assertContains(['@id' => 'https://www.ica.org/standards/RiC/ontology#'], $info['void:vocabulary']);
        $this->assertArrayNotHasKey('dcterms:license', $info, 'no licence is claimed for every institution\'s records');
        config(['workspace.sparql.url' => '']);
        $this->get('/api/ric/v1/sparql/info')->assertStatus(503);
    }

    public function test_the_endpoint_forwards_a_query_and_refuses_an_update(): void
    {
        $this->held = ['https://riverside.example.org/record/one'];
        $this->post('/sparql', ['query' => "PREFIX rico: <https://www.ica.org/standards/RiC/ontology#>\nSELECT ?g WHERE { GRAPH ?g { ?s a rico:Record } }"])
            ->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertJsonPath('results.bindings.0.g.value', 'https://riverside.example.org/record/one');
        $this->get('/sparql?query='.rawurlencode('ASK { ?s ?p ?o }'))->assertOk();
        $this->post('/sparql', ['query' => 'INSERT DATA { <a:b> <a:c> <a:d> }'])->assertStatus(400);
        $this->post('/sparql', ['query' => 'SELECT * WHERE { ?s ?p ?o } ; DROP ALL'])->assertStatus(400);
        $this->post('/sparql', ['query' => 'DELETE WHERE { ?s ?p ?o }'])->assertStatus(400);
        $this->get('/sparql')->assertStatus(400);
        $this->assertCount(2, collect($this->sent)->where(0, 'QUERY'), 'an update never reaches the store');
        // Each entity is a named graph: a query that names none is asked of their union, one that names its graphs keeps them.
        [$graphs, $ask] = collect($this->sent)->where(0, 'QUERY')->values()->all();
        $this->assertNull($graphs[2], 'GRAPH ?g: the named graphs as they are');
        $this->assertSame('urn:x-arq:UnionGraph', $ask[2], 'no graph named: all of them');
        // A variable or IRI that only spells from or graph names no graph: the query is still asked of the union.
        foreach (['SELECT ?from ?to WHERE { ?d <https://www.ica.org/standards/RiC/ontology#beginningDate> ?from }',
            'SELECT * WHERE { ?s <https://example.org/graph/from> $graph } # FROM nothing'] as $query) {
            $this->assertFalse(SparqlController::namesGraphs($query), $query);
        }
        $this->assertTrue(SparqlController::namesGraphs('select * from <urn:x> where { ?s ?p ?o }'));

        $this->get('/discover/explore')->assertOk()->assertSee('<spar-natural', false)->assertSee(route('sparnatural.config'), false);
        $this->get('/discover/explore')->assertSee('element.expandSparql(event.detail.queryString)', false);
        $this->get(route('discover.home'))->assertSee(route('discover.explore'), false);
        config(['workspace.sparql.url' => '']);
        $this->post('/sparql', ['query' => 'ASK { ?s ?p ?o }'])->assertStatus(503);
        $this->get('/discover/explore')->assertOk()->assertDontSee('<spar-natural', false);
        $this->get(route('discover.home'))->assertDontSee(route('discover.explore'), false);
    }

    public function test_sparnatural_is_configured_from_the_shapes_and_the_relation_types(): void
    {
        $turtle = $this->get('/sparnatural/config.ttl')->assertOk()->assertHeader('Content-Type', 'text/turtle; charset=utf-8')->getContent();
        $graph = new Graph;
        $graph->parse($turtle, 'turtle');
        $entities = collect($graph->allOfType('http://www.w3.org/ns/shacl#NodeShape'))->mapWithKeys(fn ($s) => [$s->getResource('sh:targetClass')->getUri() => $s]);
        foreach (['Record', 'RecordSet', 'Person', 'CorporateBody', 'Place', 'Activity'] as $class) {
            $this->assertTrue($entities->has('https://www.ica.org/standards/RiC/ontology#'.$class), $class);
        }
        $record = $entities['https://www.ica.org/standards/RiC/ontology#Record'];
        $properties = collect($record->allResources('sh:property'));
        $this->assertTrue($properties->contains(fn ($p) => $p->getResource('dash:propertyRole')?->getUri() === 'http://datashapes.org/dash#LabelRole'), 'a record is named by its title');
        $this->assertTrue($properties->contains(fn ($p) => str_ends_with((string) $p->getResource('sh:node')?->getUri(), '#Person')), 'a record links to a person');
        // A society to its members: the relation types between people and groups are links too.
        $body = collect($entities['https://www.ica.org/standards/RiC/ontology#CorporateBody']->allResources('sh:property'));
        $this->assertTrue($body->contains(fn ($p) => $p->getResource('sh:path')?->getUri() === 'https://www.ica.org/standards/RiC/ontology#hasOrHadMember'
            && str_ends_with((string) $p->getResource('sh:node')?->getUri(), '#Person')), 'a corporate body has or had members');
        $this->assertSame($turtle, app(SparnaturalConfig::class)->turtle(), 'cached');
    }

    public function test_the_explorer_offers_only_what_the_published_graph_holds(): void
    {
        $this->linked = [['CorporateBody', 'hasOrHadMember', 'Person'], ['Record', 'hasOrHadSubject', 'Person']];
        $graph = app(SparnaturalConfig::class)->build();
        $entities = collect($graph->allOfType('http://www.w3.org/ns/shacl#NodeShape'))->mapWithKeys(fn ($s) => [str_replace('https://www.ica.org/standards/RiC/ontology#', '', $s->getResource('sh:targetClass')->getUri()) => $s]);
        $this->assertSame(['CorporateBody', 'Person', 'Record'], $entities->keys()->sort()->values()->all());
        $this->assertSame('organisation', (string) $entities['CorporateBody']->getLiteral('rdfs:label'));
        $this->assertLessThan((int) (string) $entities['Record']->getLiteral('sh:order'), (int) (string) $entities['Person']->getLiteral('sh:order'), 'people before records');
        $links = collect($entities['CorporateBody']->allResources('sh:property'))->filter(fn ($p) => $p->getResource('sh:node') !== null);
        $this->assertSame(['https://www.ica.org/standards/RiC/ontology#hasOrHadMember'], $links->map(fn ($p) => $p->getResource('sh:path')->getUri())->values()->all());
        // A question to start from is offered where the graph answers it, and the page says when nothing does.
        $this->get('/discover/explore')->assertOk()->assertSee('Which people are the records about?')->assertDontSee('Which people were related by family?')
            ->assertSee('Nothing published answers this question.')->assertSee('id="explore-run"', false);
        // The headings of the answer are in the reader's language.
        $this->get('/discover/explore')->assertSee('"RecordSet":"collection, series or file"', false);
        $this->get('/discover/explore?lang=af')->assertOk()->assertSee('"Person":"persoon"', false)->assertSee('"Position":"posisie"', false)->assertSee('Wys of versteek in die antwoord')->assertSee('"RecordSet":"versameling, reeks of l', false)->assertDontSee('"CorporateBody":"organisation"', false);
    }

    public function test_resourcesync_lists_what_is_published_changed_and_withdrawn(): void
    {
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        $letter = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'Letter of 3 May 1902', 'en', null, $holder, 'L1');
        $draft = app(RecordService::class)->create($this->institution, self::LEVEL.'item', 'A draft letter', 'en', null, $holder, 'L2');
        foreach ([$holder, $letter] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->admin);
        }
        Deprecation::create(['institution_id' => $this->institution->id, 'subject_table' => 'record_resources', 'subject_id' => $draft->id, 'iri' => 'https://riverside.example.org/record/gone',
            'ric_class' => 'rico:Record', 'was_public' => true, 'deprecated_at' => now()]);

        $this->get('/.well-known/resourcesync')->assertOk()->assertSee('capability="description"', false)->assertSee(route('resourcesync.capabilities'), false);
        $this->get('/resourcesync/capabilitylist.xml')->assertOk()->assertSee('capability="resourcelist"', false)->assertSee(route('resourcesync.changes'), false);
        $list = simplexml_load_string($this->get('/resourcesync/resourcelist.xml')->assertOk()->getContent());
        $locs = array_map('strval', $list->xpath('//*[local-name()="loc"]'));
        $this->assertEqualsCanonicalizing([$holder->iri, $letter->iri], $locs, 'a draft never');

        $changes = $this->get('/resourcesync/changelist.xml?from='.rawurlencode(now()->subHour()->toAtomString()))->assertOk()->getContent();
        $this->assertStringContainsString('<loc>'.$letter->iri.'</loc>', $changes);
        $this->assertStringContainsString('<loc>https://riverside.example.org/record/gone</loc>', $changes);
        $this->assertStringContainsString('change="deleted"', $changes);
        $this->assertStringNotContainsString('<loc>'.$letter->iri.'</loc>', $this->get('/resourcesync/changelist.xml?from='.rawurlencode(now()->addHour()->toAtomString()))->getContent());
        $this->get('/resourcesync/changelist.xml?from=yesterday-ish')->assertStatus(400);
        $this->assertStringContainsString('<loc>https://riverside.example.org/record/gone</loc>', $this->get('/resourcesync/changelist.xml')->getContent(), 'thirty days back unless asked');
        config(['workspace.resourcesync.page_size' => 1]);
        $first = $this->get('/resourcesync/resourcelist.xml')->getContent();
        $this->assertSame(1, substr_count($first, '<url>'));
        $this->assertStringContainsString('rel="next" href="'.e(route('resourcesync.resources', ['page' => 2])).'"', $first);
        $second = $this->get('/resourcesync/resourcelist.xml?page=2')->getContent();
        $this->assertStringContainsString('rel="prev"', $second);
        $this->assertStringNotContainsString('rel="next"', $second);
    }
}
