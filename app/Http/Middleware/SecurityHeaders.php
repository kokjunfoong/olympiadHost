<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Security headers of every web response, and a Content-Security-Policy on HTML pages.
 * Inline scripts run only with the request's nonce (Vite::cspNonce(), also used by @vite and Livewire).
 * PDFs and other files get no CSP, so the browser's PDF viewer keeps working, and may be framed by
 * this site's own pages (the editors preview PDFs in an iframe); HTML pages may not be framed at all.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $csp = (bool) config('olym.csp.enabled', true);
        if ($csp) {
            // Set before the view renders so every nonce on the page is this one.
            Vite::useCspNonce();
        }

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        if (! self::isHtml($response)) {
            $headers->set('X-Frame-Options', 'SAMEORIGIN');

            return $response;
        }

        $headers->set('X-Frame-Options', 'DENY');
        if ($csp && ($nonce = Vite::cspNonce())) {
            $name = config('olym.csp.report_only') ? 'Content-Security-Policy-Report-Only' : 'Content-Security-Policy';
            $headers->set($name, self::policy($request, $nonce));
        }

        return $response;
    }

    public static function policy(Request $request, string $nonce): string
    {
        $cdn = 'https://cdn.ckeditor.com';
        $fonts = 'https://fonts.bunny.net';

        return implode('; ', [
            "default-src 'self'",
            // Alpine (bundled in Livewire 3) evaluates x-data / x-on expressions with new Function(),
            // and Livewire 3 ships no CSP-safe build, so 'unsafe-eval' is needed for them to run.
            "script-src 'self' 'nonce-$nonce' 'unsafe-eval' $cdn",
            "style-src 'self' 'unsafe-inline' $fonts $cdn",
            "font-src 'self' $fonts data:",
            "img-src 'self' data: blob:",
            trim("connect-src 'self' ".self::liveSource($request)),
            "frame-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }

    /** The Reverb websocket the browser opens (resources/js/bootstrap.js), or '' when live updates are off. */
    private static function liveSource(Request $request): string
    {
        $live = (array) config('olym.live', []);
        if (empty($live['enabled']) || empty($live['key'])) {
            return '';
        }
        $secure = ($live['scheme'] ?? null) ? $live['scheme'] === 'https' : $request->isSecure();
        $host = $live['host'] ?: $request->getHost();
        $port = $live['port'] ?: ($secure ? 443 : 80);

        return ($secure ? 'wss' : 'ws')."://$host:$port";
    }

    private static function isHtml(Response $response): bool
    {
        $type = (string) $response->headers->get('Content-Type', '');

        // A view response may not have its Content-Type yet; Symfony sets text/html when it is sent.
        return $type === '' ? ! $response instanceof BinaryFileResponse && ! $response instanceof StreamedResponse
            : str_starts_with(strtolower($type), 'text/html');
    }
}
