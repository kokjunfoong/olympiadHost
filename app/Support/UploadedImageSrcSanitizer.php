<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Keeps an <img src> only when it points at this app's own upload folder
 * (/storage/uploads/..., relative or on the app's host), so user HTML cannot
 * load tracking pixels or make the viewer's browser call arbitrary URLs.
 */
final class UploadedImageSrcSanitizer implements AttributeSanitizerInterface
{
    public const PREFIX = '/storage/uploads/';

    public function getSupportedElements(): array
    {
        return ['img'];
    }

    public function getSupportedAttributes(): array
    {
        return ['src', 'srcset'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        // srcset could name other hosts; uploads never need it.
        if ($attribute === 'srcset') {
            return null;
        }

        return self::isAllowed($value) ? $value : null;
    }

    public static function isAllowed(string $src): bool
    {
        $src = trim($src);
        if ($src === '' || str_starts_with($src, '//') || str_contains($src, '\\')) {
            return false;
        }

        $parts = parse_url($src);
        if ($parts === false) {
            return false;
        }

        if (isset($parts['scheme']) || isset($parts['host'])) {
            if (! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
                || isset($parts['user']) || isset($parts['pass'])
                || ! in_array(self::origin($parts), self::allowedOrigins(), true)) {
                return false;
            }
        }

        $path = $parts['path'] ?? '';

        // Browsers resolve dot segments, also percent-encoded ones (%2e%2e), before requesting.
        $decoded = strtolower(rawurldecode($path));

        return str_starts_with($path, self::PREFIX)
            && ! preg_match('#/\.\.?(/|$)#', $decoded)
            && ! str_contains($decoded, '%2e');
    }

    /** @param array<string, mixed> $p */
    private static function origin(array $p): string
    {
        $scheme = strtolower((string) $p['scheme']);
        $port = $p['port'] ?? ($scheme === 'https' ? 443 : 80);

        return strtolower((string) ($p['host'] ?? '')).':'.$port;
    }

    
    private static function allowedOrigins(): array
    {
        $origins = [];
        $app = parse_url((string) config('app.url'));
        if (is_array($app) && isset($app['scheme'], $app['host'])) {
            $origins[] = self::origin($app);
        }
        if (app()->bound('request') && ! app()->runningInConsole()) {
            $req = request();
            $origins[] = strtolower($req->getHost()).':'.$req->getPort();
        }

        return $origins;
    }
}
