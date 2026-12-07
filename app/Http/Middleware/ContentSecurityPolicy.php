<?php

// OpenRiC Workspace - the Content-Security-Policy of every HTML page (audit of 4 December 2026: pages sent none).
// Enforced since v0.0.181: scripts only from the Workspace itself or an inline block carrying this request's nonce, so an
// injected script or event handler does not run. The page actions that were inline handlers (onclick and the like) are
// data attributes handled by layouts/_actions.blade.php. Images and fetches may come from other sites (federated
// thumbnails, other institutions' IIIF manifests and image services); styles may be inline (1,300 style attributes).
// Browsers report what the policy blocks to /csp-report, which logs it. Files keep the stricter sandbox policy
// FileResponse sets.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

class ContentSecurityPolicy
{
    public const PERMISSIONS = 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), serial=(), bluetooth=(), interest-cohort=()';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);
        if (! str_starts_with((string) $response->headers->get('Content-Type'), 'text/html') || $response->headers->has('Content-Security-Policy')) {
            return $response;
        }
        $response->headers->set('Content-Security-Policy', self::policy($nonce));
        $response->headers->set('Permissions-Policy', self::PERMISSIONS);

        return $response;
    }

    public static function policy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-$nonce' 'wasm-unsafe-eval'", // the 3D viewer decodes models in WebAssembly; JavaScript eval stays blocked
            "style-src 'self' 'unsafe-inline'", // ponytail: 1,300+ style attributes; moving them to classes is its own piece of work
            "img-src 'self' data: blob: https:", // federated and harvested thumbnails come from other institutions
            "font-src 'self' data:",
            "connect-src 'self' https:", // IIIF manifests and image services of other institutions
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
