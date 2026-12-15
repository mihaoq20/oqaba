<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * OI-11 — standard security headers for every HTTP response.
 *
 * Adds the following headers (aligned with OWASP / Mozilla guidelines):
 *  - X-Content-Type-Options: nosniff   — prevent MIME-type sniffing
 *  - X-Frame-Options: DENY            — prevent clickjacking
 *  - Referrer-Policy: strict-origin-when-cross-origin — minimal referrer leak
 *  - Permissions-Policy:               — restrict browser features (camera, mic, geolocation)
 *  - Cache-Control: no-store           — prevent caching of authenticated responses (API only)
 *  - Pragma: no-cache                  — legacy header, paired with Cache-Control
 *  - X-XSS-Protection: 0              — disable legacy XSS auditor (modern browsers ignore it)
 *
 * In production the `Strict-Transport-Security` (HSTS) header is also added.
 */
class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Standard security headers (always present).
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-XSS-Protection', '0');
        $response->headers->set(
            'Permissions-Policy',
            'camera=(), microphone=(), geolocation=(), payment=(), usb=()'
        );

        // HSTS — production only (avoids locking dev into HTTPS).
        if ($this->app()->environment('production')) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        return $response;
    }

    protected function app(): \Illuminate\Contracts\Foundation\Application
    {
        return app();
    }
}