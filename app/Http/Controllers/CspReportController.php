<?php

// OpenRiC Workspace - where browsers send what the report-only Content-Security-Policy would have blocked (audit of
// 4 December 2026). Each report is logged with its page, directive and blocked source only, so the inline handlers and
// outside sources still in use can be found before the policy is enforced. Anyone may send one, so it is throttled,
// capped in size and never stored beyond the log.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class CspReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $body = substr((string) $request->getContent(), 0, 8192);
        $report = json_decode($body, true)['csp-report'] ?? null;
        if (is_array($report)) {
            Log::warning('csp-report', array_map(fn ($v) => Str::limit((string) $v, 300), array_filter([
                'page' => $report['document-uri'] ?? null,
                'directive' => $report['effective-directive'] ?? $report['violated-directive'] ?? null,
                'blocked' => $report['blocked-uri'] ?? null,
                'source' => isset($report['source-file']) ? $report['source-file'].':'.($report['line-number'] ?? '') : null,
                'sample' => $report['script-sample'] ?? null,
            ], fn ($v) => $v !== null)));
        }

        return response()->noContent();
    }
}
