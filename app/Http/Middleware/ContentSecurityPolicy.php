<?php

// OpenRiC Workspace - the Content-Security-Policy of every HTML page (audit of 4 December 2026: pages sent none).
// Two headers. The enforced one holds what can break nothing today: no plugins, no <base> pointing elsewhere, no
// framing by another site, and the browser features the Workspace never uses switched off. The report-only one is the
// policy the pages are moving to: scripts only from the Workspace itself or an inline block carrying this request's
// nonce, every request to the Workspace itself. Browsers report what it would block to /csp-report (logged, nothing
// blocked), so the inline event handlers still in some views (onclick and the like) can be found and moved into
// scripts before the policy is enforced. Files keep the stricter sandbox policy FileResponse sets.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class ContentSecurityPolicy
{
    public const ENFORCED = "object-src 'none'; base-uri 'self'; frame-ancestors 'self'";

    public const PERMISSIONS = 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), serial=(), bluetooth=(), interest-cohort=()';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        if (! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html') || $response->headers->has('Content-Security-Policy')) {
            return $response;
        }
        $response->headers->set('Content-Security-Policy', self::ENFORCED);
        $response->headers->set('Content-Security-Policy-Report-Only', self::reportOnly($nonce));
        $response->headers->set('Permissions-Policy', self::PERMISSIONS);

        return $response;
    }

    public static function reportOnly(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-$nonce'",
            "style-src 'self' 'unsafe-inline'", // ponytail: 1,300+ style attributes; moving them to classes is its own piece of work
            "img-src 'self' data: blob: https:", // federated and harvested thumbnails come from other institutions
            "font-src 'self' data:",
            "connect-src 'self'",
            "media-src 'self' blob:",
            "worker-src 'self' blob:",
            "frame-src 'self'",
            "form-action 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "frame-ancestors 'self'",
            'report-uri '.route('csp-report', [], false),
        ]);
    }
}
