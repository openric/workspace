<?php

// OpenRiC Workspace - which modules an installation offers (roadmap R1 hardening, external audit of 8 November 2026,
// finding F08): with none named, an experimental module's addresses answer 404 and leave the menus and the pages that
// link to them, while the supported ones are untouched; naming a module, or "all", brings it back; every module's
// patterns name real routes, and none takes a supported one.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Access\RoleService;
use App\Accounts\AccountService;
use App\Description\PublicationService;
use App\Description\RecordService;
use App\Description\RepositoryService;
use App\Models\Institution;
use App\Models\User;
use App\Support\Modules;
use App\Support\Vocab;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

class ModulesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private string $record;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loadBundledVocabularies();
        $institution = Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://riverside.example.org']);
        app(RoleService::class)->seedDefaults($institution);
        $this->admin = app(AccountService::class)->create($institution, 'Admin', 'admin@riverside.example.org', 'correct horse battery staple');
        app(AccountService::class)->grantTemplateRole($this->admin, 'administrator');
        $holder = app(RepositoryService::class)->create($institution, 'Riverside Archives', 'en', 'RA');
        $fonds = app(RecordService::class)->create($institution, Vocab::BASE.'level-of-description/fonds', 'Minutes of the council', 'en', null, $holder, 'RPC');
        foreach ([$holder, $fonds] as $entity) {
            app(PublicationService::class)->apply($entity, 'publish', null, false, $this->admin);
        }
        $this->record = $fonds->id;
    }

    public function test_with_none_named_the_experimental_modules_are_gone_and_the_supported_ones_stay(): void
    {
        config(['workspace.modules' => '']);
        $this->assertSame([], Modules::enabled());
        $this->actingAs($this->admin)->get(route('shop.orders'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('reading-room.desk'))->assertNotFound();
        $this->actingAs($this->admin)->get(route('webhooks.index'))->assertNotFound();
        $this->get(route('discover.research-leads'))->assertNotFound();

        $this->actingAs($this->admin)->get(route('records.index'))->assertOk()->assertDontSee(route('reading-room.desk'))->assertDontSee(route('shop.orders'))
            ->assertSee(route('accessions.index'));
        $this->actingAs($this->admin)->get(route('records.show', $this->record))->assertOk()->assertDontSee(route('research.studio', ['records', $this->record]))->assertDontSee(route('research.rights-policies', $this->record));
        $this->get(route('discover.record', $this->record))->assertOk()->assertDontSee(route('discover.transcribe', $this->record));
        $this->get(route('discover.ways-in'))->assertOk()->assertDontSee(route('discover.languages'));
    }

    public function test_a_module_named_or_all_is_offered(): void
    {
        config(['workspace.modules' => 'shop, Webhooks']);
        $this->assertSame(['shop', 'webhooks'], Modules::enabled());
        $this->actingAs($this->admin)->get(route('shop.orders'))->assertOk();
        $this->actingAs($this->admin)->get(route('reading-room.desk'))->assertNotFound();

        config(['workspace.modules' => 'dois']);
        $this->actingAs($this->admin)->get(route('research.services.settings'))->assertOk();
        $this->actingAs($this->admin)->get(route('research.profile'))->assertNotFound();

        config(['workspace.modules' => 'all']);
        $this->actingAs($this->admin)->get(route('reading-room.desk'))->assertOk();
        $this->get(route('discover.record', $this->record))->assertSee(route('discover.transcribe', $this->record));
    }

    public function test_every_module_names_real_routes_and_no_supported_one(): void
    {
        $names = collect(Route::getRoutes()->getRoutes())->map->getName()->filter()->values();
        foreach (Modules::EXPERIMENTAL as $module => $patterns) {
            foreach ($patterns as $pattern) {
                $this->assertTrue($names->contains(fn ($n) => Str::is($pattern, $n)), "$module: $pattern names no route");
            }
        }
        foreach (['records.show', 'agents.show', 'accessions.index', 'discover.record', 'discover.home', 'api.oai', 'site.page', 'site.landing-page', 'clearance.request', 'imports.index', 'iiif.manifest'] as $supported) {
            $this->assertSame([], Modules::of($supported), "$supported is supported");
        }
    }

    /**
     * Every route has a name, so it belongs to a module or to none knowingly; one with no name is not offered at all
     * (the outside review of 4 December 2026, OR-02: POST /register had none, and stayed open with research off).
     */
    public function test_every_route_has_a_name_and_one_without_is_not_offered(): void
    {
        $unnamed = collect(Route::getRoutes()->getRoutes())->filter(fn ($r) => $r->getName() === null)->map->uri()->values()->all();
        // The framework's health check alone, which runs no middleware at all.
        $this->assertSame(['up'], $unnamed);
        $this->assertFalse(Modules::routeOn(null));
        $this->assertFalse(Modules::routeOn(''));
    }

    /**
     * A controller whose routes are split between modules, or between a module and the supported core, is a place where
     * a new route can be put on the wrong side: each such controller is listed here after review, and a new one fails.
     */
    public function test_no_controller_mixes_modules_unless_reviewed(): void
    {
        $reviewed = [
            // The heritage register and the endangered network's peer exchange: two modules, no supported route.
            'App\Http\Controllers\PublicHeritageController' => ['federation', 'heritage'],
            // Static pages are core; articles are their own module.
            'App\Http\Controllers\SiteController' => ['-', 'articles'],
            'App\Http\Controllers\SiteAdminController' => ['-', 'articles', 'dashboards'],
            // Cite this record is core; the rest is research.
            'App\Http\Controllers\ResearchToolsController' => ['-', 'research'],
            // DataCite settings serve DOIs without the rest of research.
            'App\Http\Controllers\ResearchFundingController' => ['research', 'research,dois'],
            // Information packages are core; Archivematica is its own module.
            'App\Http\Controllers\PackageController' => ['-', 'archivematica'],
        ];
        $found = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            $found[explode('@', $route->getActionName())[0]][implode(',', Modules::of($route->getName())) ?: '-'] = true;
        }
        $mixed = collect($found)->filter(fn ($groups) => count($groups) > 1)->map(fn ($groups) => collect(array_keys($groups))->sort()->values()->all())->sortKeys()->all();
        $this->assertSame(collect($reviewed)->sortKeys()->all(), $mixed);
    }

    /** With no module offered, every route of every experimental module answers 404, signed in or not, whatever its method. */
    public function test_with_none_offered_every_experimental_route_is_not_found(): void
    {
        config(['workspace.modules' => '']);
        $checked = 0;
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (Modules::of($route->getName()) === []) {
                continue;
            }
            $this->assertFalse(Modules::routeOn($route->getName()), $route->getName());
            $uri = '/'.preg_replace('/\{[^}]+\}/', '00000000-0000-4000-8000-000000000000', ltrim($route->uri(), '/'));
            $method = collect($route->methods())->first(fn ($m) => $m !== 'HEAD');
            foreach ([null, $this->admin] as $who) {
                $who ? $this->actingAs($who) : auth()->logout();
                $status = $this->call($method, $uri)->getStatusCode();
                // 404, or 405 where a placeholder makes the address another route's; never an answer from the module.
                $this->assertContains($status, [404, 405], "$method $uri answered $status with the module off");
            }
            $checked++;
        }
        $this->assertGreaterThan(200, $checked);
    }
}
