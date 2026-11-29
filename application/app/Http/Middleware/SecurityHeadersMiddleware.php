<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        if (config('security.noindex')) {
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        }

        if ($this->shouldSendHsts($request)) {
            $maxAge = max(0, (int) config('security.hsts.max_age', 31536000));
            $hsts = "max-age={$maxAge}";

            if (config('security.hsts.include_subdomains')) {
                $hsts .= '; includeSubDomains';
            }

            if (config('security.hsts.preload')) {
                $hsts .= '; preload';
            }

            $response->headers->set('Strict-Transport-Security', $hsts);
        }

        if ($this->shouldSendCsp()) {
            $headerName = config('security.csp.report_only')
                ? 'Content-Security-Policy-Report-Only'
                : 'Content-Security-Policy';

            $response->headers->set($headerName, $this->buildCspPolicy($request));
        }

        return $response;
    }

    private function shouldSendHsts(Request $request): bool
    {
        if (app()->environment(['local', 'testing'])) {
            return false;
        }

        if (! config('security.hsts.enabled')) {
            return false;
        }

        return $request->isSecure() || (bool) config('security.force_https');
    }

    private function shouldSendCsp(): bool
    {
        if (! config('security.csp.enabled')) {
            return false;
        }

        // Allow Vite HMR dev server in local development when hot-reloading.
        if (app()->environment('local') && file_exists(public_path('hot'))) {
            return false;
        }

        return true;
    }

    private function buildCspPolicy(Request $request): string
    {
        $directives = [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: https:",
            "font-src 'self'",
            "connect-src 'self'",
            "frame-src 'self'",
            "frame-ancestors 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ];

        if (! app()->environment(['local', 'testing']) && ($request->isSecure() || config('security.force_https'))) {
            $directives[] = 'upgrade-insecure-requests';
        }

        return implode('; ', $directives);
    }
}
