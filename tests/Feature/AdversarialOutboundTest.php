<?php

// OpenRiC Workspace - adversarial tests of requests to addresses someone else gave (roadmap R1, after the external audit
// of 8 November 2026): a peer, harvest source, webhook, sign-in provider or SPARQL query must never make the server ask
// an address inside its own network, by naming it, by a name that resolves to it, or by a redirect to it.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Accounts\Oidc\Client;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Federation\Connectors;
use App\Federation\FederatedSearch;
use App\Http\Controllers\SparqlController;
use App\Models\Concept;
use App\Models\FederationPeer;
use App\Models\Institution;
use App\Models\User;
use App\Models\Webhook;
use App\Support\OutboundAddress;
use App\Support\Vocab;
use App\Vocabulary\SkosImporter;
use App\Webhooks\Webhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use ReflectionMethod;
use Tests\TestCase;

class AdversarialOutboundTest extends TestCase
{
    use RefreshDatabase;

    private Institution $institution;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        app(SkosImporter::class)->import(file_get_contents(base_path('tests/Fixtures/role-type.ttl')));
        $this->institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        app(RoleService::class)->seedDefaults($this->institution);
        $this->admin = app(AccountService::class)->create($this->institution, 'Admin', 'admin@example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        config(['workspace.webhooks_check_hosts' => true]);
    }

    public function test_no_inside_address_is_public_however_it_is_written(): void
    {
        foreach (['http://127.0.0.1/', 'http://localhost:8002/ai/v1', 'http://127.1/', 'http://2130706433/', 'http://0x7f000001/', 'http://0177.0.0.1/', 'http://0.0.0.0/',
            'http://10.0.0.5/', 'http://172.16.4.4/', 'http://192.168.0.76:11434/api/tags', 'http://169.254.169.254/latest/meta-data/', 'http://100.64.0.1/',
            'http://[::1]/', 'http://[::ffff:127.0.0.1]/', 'http://[::ffff:7f00:1]/', 'http://[fe80::1]/', 'http://[fd00::1]/', 'http://[::]/',
            'https://user@8.8.8.8/', 'https://user:secret@8.8.8.8/', 'ftp://8.8.8.8/', 'file:///etc/passwd', 'gopher://8.8.8.8:70/', 'javascript:alert(1)', 'dict://8.8.8.8:11211/',
            'http:///etc/passwd', '//8.8.8.8/', ''] as $url) {
            $this->assertFalse(OutboundAddress::isPublic($url), "taken as public: $url");
            $this->assertFalse(Webhooks::publicUrl($url), "taken as public by webhooks: $url");
        }
        $this->assertTrue(OutboundAddress::isPublic('https://8.8.8.8/hook'));
        $this->assertTrue(OutboundAddress::isPublic('http://[2001:4860:4860::8888]:8080/oai'));
    }

    public function test_a_public_address_is_pinned_to_the_address_checked_and_no_redirect_is_followed(): void
    {
        $this->assertSame(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ['8.8.8.8:443:8.8.8.8']]], OutboundAddress::options('https://8.8.8.8/x'));
        $this->assertSame(['allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => ['2001:4860:4860::8888:8080:[2001:4860:4860::8888]']]],
            OutboundAddress::options('http://[2001:4860:4860::8888]:8080/oai'));
        $this->assertNull(OutboundAddress::tryOptions('http://169.254.169.254/'));
        $this->expectException(InvalidArgumentException::class);
        OutboundAddress::options('http://localhost/');
    }

    public function test_where_the_address_check_is_off_a_redirect_is_still_not_followed(): void
    {
        config(['workspace.webhooks_check_hosts' => false]);
        $this->assertSame(['allow_redirects' => false], OutboundAddress::options('http://peer.internal/x'));
        // A wrong scheme or a user part is refused even then.
        $this->assertNull(OutboundAddress::tryOptions('file:///etc/passwd'));
        $this->assertNull(OutboundAddress::tryOptions('https://user@peer.internal/'));
    }

    public function test_a_webhook_receiver_that_redirects_inside_is_not_followed(): void
    {
        config(['workspace.webhooks_check_hosts' => false]);
        Http::fake(['hooks.example.org/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            '169.254.169.254/*' => Http::response('the instance role key', 200)]);
        // The control: the faked client does follow a redirect when nothing stops it.
        Http::get('https://hooks.example.org/control');
        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'http://169.254.169.254/'));
        Http::fake(['hooks.example.org/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            '169.254.169.254/*' => Http::response('the instance role key', 200)]);

        $this->actingAs($this->admin)->post(route('webhooks.store'), ['name' => 'Mirror', 'url' => 'https://hooks.example.org/openric',
            'events' => ['created'], 'entity_kinds' => ['records'], 'is_active' => 1])->assertSessionHas('secret');
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/fonds', 'Council records', 'en', null, $holder, 'C');
        app(Webhooks::class)->flush();
        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://hooks.example.org/openric');
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), '169.254.169.254'));
        $this->assertNotNull(Webhook::sole());
    }

    public function test_a_webhook_to_an_inside_address_is_refused_when_made_and_when_sent(): void
    {
        Http::fake();
        foreach (['http://127.0.0.1:8002/ai/v1/chat', 'http://169.254.169.254/latest/', 'http://192.168.0.115:11434/api/generate'] as $url) {
            $this->actingAs($this->admin)->post(route('webhooks.store'), ['name' => 'Inside', 'url' => $url, 'events' => ['created'], 'entity_kinds' => ['records']])
                ->assertSessionHasErrors('webhooks');
        }
        // One stored before the check, or written straight to the database: still not sent.
        Webhook::create(['institution_id' => $this->institution->id, 'name' => 'Planted', 'url' => 'http://127.0.0.1:8002/ai/v1/chat', 'secret' => str_repeat('s', 40),
            'events' => ['created'], 'entity_kinds' => ['records'], 'is_active' => true, 'created_by_id' => $this->admin->id]);
        $holder = app(RepositoryService::class)->create($this->institution, 'Riverside Archives', 'en', 'RA');
        app(RecordService::class)->create($this->institution, Vocab::BASE.'level-of-description/fonds', 'Council records', 'en', null, $holder, 'C');
        rescue(fn () => app(Webhooks::class)->flush(), report: false);
        Http::assertNothingSent();
    }

    public function test_a_dspace_peer_whose_rest_address_is_inside_is_not_asked(): void
    {
        Http::fake();
        $peer = FederationPeer::create(['institution_id' => $this->institution->id, 'name' => 'DSpace peer', 'type_id' => Concept::where('iri', Vocab::BASE.'federation-peer-type/dspace')->value('id'),
            'is_active' => true, 'search_enabled' => true, 'base_url' => 'https://8.8.8.8', 'config' => ['rest_base_url' => 'http://127.0.0.1:8080/server/api']]);
        try {
            app(Connectors::class)->search($peer, 'bridge');
            $this->fail('an inside REST address was asked');
        } catch (InvalidArgumentException) {
            $this->addToAssertionCount(1);
        }
        // Through the federated search as a whole: the peer fails on its own, and nothing was sent.
        app(FederatedSearch::class)->search($this->institution, 'bridge', $this->admin);
        Http::assertNothingSent();
    }

    public function test_a_federated_peer_whose_address_resolves_inside_is_skipped(): void
    {
        Http::fake();
        FederationPeer::create(['institution_id' => $this->institution->id, 'name' => 'Loopback peer', 'type_id' => Concept::where('iri', Vocab::BASE.'federation-peer-type/workspace')->value('id'),
            'is_active' => true, 'search_enabled' => true, 'base_url' => 'http://localhost:8002']);
        app(FederatedSearch::class)->search($this->institution, 'bridge', $this->admin);
        Http::assertNothingSent();
    }

    public function test_a_sparql_query_that_asks_another_endpoint_is_not_run(): void
    {
        config(['workspace.sparql.url' => 'http://fuseki.test:3030', 'workspace.sparql.dataset' => 'workspace']);
        Http::fake(['fuseki.test:3030/*' => Http::response(['head' => ['vars' => []], 'results' => ['bindings' => []]], 200, ['Content-Type' => 'application/sparql-results+json'])]);
        foreach (['SELECT * WHERE { SERVICE <http://169.254.169.254/latest/meta-data/> { ?s ?p ?o } }',
            'SELECT * WHERE { service <http://127.0.0.1:8002/> { ?s ?p ?o } }',
            "PREFIX ex: <http://example.org/>\nSELECT * WHERE {\n  SERVICE SILENT <http://192.168.0.76:11434/> { ?s ?p ?o }\n}",
            'SELECT * WHERE { SERVICE ?endpoint { ?s ?p ?o } VALUES ?endpoint { <http://127.0.0.1/> } }',
            'ASK { SERVICE<http://127.0.0.1/>{?s ?p ?o} }'] as $query) {
            $this->get('/sparql?query='.rawurlencode($query))->assertStatus(400)->assertSee('SERVICE');
        }
        Http::assertNothingSent();
        // The word in a string, an IRI, a comment or a variable is no call: those queries run.
        foreach (['SELECT ?service WHERE { ?s <http://example.org/service> ?service }', 'SELECT * WHERE { ?s ?p "SERVICE <http://127.0.0.1/>" } # SERVICE'] as $query) {
            $this->assertFalse(SparqlController::callsOut($query), $query);
            $this->get('/sparql?query='.rawurlencode($query))->assertOk();
        }
    }

    public function test_a_sign_in_provider_cannot_send_the_server_inside(): void
    {
        Http::fake();
        // A discovery document may name any token or keys address; each is asked through fetchURL, which must refuse.
        $client = new Client('https://8.8.8.8/realms/x');
        $fetch = new ReflectionMethod($client, 'fetchURL');
        foreach (['http://127.0.0.1:8080/realms/x/protocol/openid-connect/token', 'http://169.254.169.254/latest/meta-data/', 'http://localhost/certs'] as $url) {
            try {
                $fetch->invoke($client, $url);
                $this->fail("asked $url");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
        Http::assertNothingSent();
    }
}
