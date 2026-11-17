<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Browser hardening headers for every web response, including a nonce-based
 * Content-Security-Policy.
 *
 * Script policy: only our own bundles and <script nonce="..."> blocks run.
 * Inline event handlers (onclick="...") and injected <script> tags are blocked.
 * 'unsafe-eval' is required by Alpine.js (it compiles x-* expressions with
 * new Function); moving to the @alpinejs/csp build would let us drop it.
 *
 * Style policy keeps 'unsafe-inline': Alpine's :style bindings, Select2 and the
 * print sheets set inline styles. Styles cannot execute script.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Must be set before views render so @vite and Vite::cspNonce() share it.
        Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->remove('X-Powered-By');

        // A controller may set a stricter policy of its own (e.g. served attachments).
        if (config('itams.security.csp') && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->policy(Vite::cspNonce()));
        }

        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Authenticated pages hold asset/employee data: never cache them.
        if ($request->user() !== null) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }

    private function policy(string $nonce): string
    {
        [$devHttp, $devWs] = $this->viteDevServer();

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'nonce-{$nonce}'", "'unsafe-eval'", $devHttp],
            'style-src' => ["'self'", "'unsafe-inline'", $devHttp],
            'img-src' => ["'self'", 'data:', 'blob:', $devHttp],
            'font-src' => ["'self'", 'data:', $devHttp],
            'connect-src' => ["'self'", $devHttp, $devWs],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            'form-action' => ["'self'"],
            'frame-ancestors' => ["'none'"],
            'frame-src' => ["'self'"],
        ];

        return collect($directives)
            ->map(fn (array $sources, string $name) => $name.' '.implode(' ', array_filter($sources)))
            ->implode('; ');
    }

    /**
     * While `npm run dev` is running (public/hot exists), assets come from the
     * Vite dev server, so its origin is allowed. Never true on a built deployment.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private function viteDevServer(): array
    {
        if (app()->isProduction() || ! Vite::isRunningHot()) {
            return [null, null];
        }

        $origin = rtrim(trim((string) @file_get_contents(Vite::hotFile())), '/');
        if (! preg_match('#^https?://[^\s/;\']+$#', $origin)) {
            return [null, null];
        }

        return [$origin, preg_replace('#^http#', 'ws', $origin)];
    }
}
