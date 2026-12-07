<?php

// OpenRiC Workspace - what the audit of 4 December 2026 asked of every page: a Content-Security-Policy (enforced since
// v0.0.181, with the inline scripts carrying the request's nonce and no inline event handlers), a
// Permissions-Policy, a place for browsers to report, and a security.txt; and a GraphQL error that says plainly that
// standard introspection is not offered.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace Tests\Feature;

use App\Http\Middleware\ContentSecurityPolicy;
use App\Models\Institution;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_page_has_a_policy_and_its_inline_scripts_carry_the_nonce(): void
    {
        $page = $this->get('/sign-in')->assertOk();
        $this->assertFalse($page->headers->has('Content-Security-Policy-Report-Only'), 'enforced, not only reported');
        $this->assertSame(ContentSecurityPolicy::PERMISSIONS, $page->headers->get('Permissions-Policy'));
        $report = (string) $page->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $report);
        $this->assertMatchesRegularExpression("/script-src 'self' 'nonce-([A-Za-z0-9+\\/=]+)'/", $report);
        $this->assertStringContainsString('report-uri /csp-report', $report);
        preg_match("/'nonce-([^']+)'/", $report, $nonce);
        $html = $page->getContent();
        $this->assertGreaterThan(0, substr_count($html, 'nonce="'.$nonce[1].'"'), 'the inline scripts carry this response\'s nonce');
        preg_match_all('/<script(?![^>]*\bsrc=)(?![^>]*application\/json)[^>]*>/', $html, $inline);
        foreach ($inline[0] as $tag) {
            $this->assertStringContainsString('nonce="'.$nonce[1].'"', $tag, 'every inline script that runs');
        }
        $this->assertNotSame($nonce[1], $this->extractNonce($this->get('/sign-in')), 'a fresh nonce for each response');
    }

    public function test_no_view_has_an_inline_event_handler_the_policy_would_block(): void
    {
        $found = [];
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $file) {
            if ($file->isFile() && preg_match_all('/<[^>]*\son[a-z]+="/', file_get_contents($file->getPathname()), $m)) {
                $found[] = str_replace(resource_path('views').'/', '', $file->getPathname());
            }
        }
        $this->assertSame([], $found, 'use the data attributes of layouts/_actions.blade.php instead');
    }

    public function test_a_response_that_is_not_a_page_gets_no_page_policy(): void
    {
        $robots = $this->get('/.well-known/security.txt')->assertOk();
        $this->assertFalse($robots->headers->has('Content-Security-Policy'));
    }

    public function test_a_browser_report_is_logged_briefly_and_anything_else_is_ignored(): void
    {
        Log::spy();
        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/csp-report'], json_encode(['csp-report' => [
            'document-uri' => 'https://riverside.example.org/discover', 'effective-directive' => 'script-src-attr', 'blocked-uri' => 'inline',
            'source-file' => 'https://riverside.example.org/discover', 'line-number' => 12, 'script-sample' => str_repeat('x', 1000)]]))->assertNoContent();
        Log::shouldHaveReceived('warning')->once()->withArgs(fn ($message, $context) => $message === 'csp-report'
            && $context['directive'] === 'script-src-attr' && $context['source'] === 'https://riverside.example.org/discover:12' && mb_strlen($context['sample']) <= 303);
        $this->call('POST', '/csp-report', [], [], [], ['CONTENT_TYPE' => 'application/json'], 'not json')->assertNoContent();
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_security_txt_names_a_contact_and_never_expires_in_the_past(): void
    {
        $text = $this->get('/.well-known/security.txt')->assertOk()->assertHeader('Content-Type', 'text/plain; charset=utf-8')->getContent();
        $this->assertStringContainsString("Contact: https://github.com/openric/workspace/security/advisories/new\n", $text);
        preg_match('/^Expires: (.+)$/m', $text, $expires);
        $this->assertTrue(now()->addMonths(11)->lt($expires[1]));
        config(['workspace.security_contact' => 'mailto:security@riverside.example.org']);
        $this->get('/.well-known/security.txt')->assertSee('Contact: mailto:security@riverside.example.org');
    }

    public function test_graphql_says_standard_introspection_is_not_offered_and_answers_its_own_schema(): void
    {
        Institution::create(['name' => 'Riverside Archives', 'base_iri' => 'https://archives.example.org']);
        $this->postJson('/api/ric/v1/graphql', ['query' => '{ __schema { types { name } } }'])
            ->assertJsonPath('errors.0.message', fn ($m) => str_contains($m, 'Standard introspection') && str_contains($m, '{ __schema }'));
        $this->postJson('/api/ric/v1/graphql', ['query' => '{ __schema }'])->assertJsonPath('data.__schema.queryType.records.kind', 'records');
        $this->postJson('/api/ric/v1/graphql', ['query' => '{ records { name { first } } }'])->assertJsonPath('errors.0.message', '"name" is a scalar; it takes no selection.');
    }

    private function extractNonce(TestResponse $response): string
    {
        preg_match("/'nonce-([^']+)'/", (string) $response->headers->get('Content-Security-Policy'), $m);

        return $m[1] ?? '';
    }
}
