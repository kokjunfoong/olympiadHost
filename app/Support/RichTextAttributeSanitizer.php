<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

/**
 * Narrows two attributes RichText would otherwise pass as-is:
 * - class: only the classes CKEditor 5 writes into content. Any other class would be styled by
 *   the page's Tailwind build, so `fixed inset-0 z-50` could lay a fake login page over the app.
 * - a href: no scheme-relative `//host` or `/\host` link, which browsers send to another site
 *   while it looks like a link inside this one.
 */
final class RichTextAttributeSanitizer implements AttributeSanitizerInterface
{
    /** Classes the editor build (resources/ckeditor) and stored image/table content use. */
    private const CLASS_PATTERN = '/\A(?:'
        .'text-(?:tiny|small|big|huge)'
        .'|marker-(?:yellow|green|pink|blue)|pen-(?:red|green)'
        .'|todo-list(?:__label(?:__description)?)?'
        .'|image|image-inline|image_resized|image-style-[a-z-]+'
        .'|table|ck-table-resized|media'
        .')\z/';

    public function getSupportedElements(): ?array
    {
        return null;
    }

    public function getSupportedAttributes(): array
    {
        return ['class', 'href'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        if ($attribute === 'href') {
            $v = ltrim($value);

            return str_starts_with($v, '//') || str_starts_with($v, '/\\') || str_starts_with($v, '\\') ? null : $value;
        }

        $kept = array_filter(preg_split('/\s+/', trim($value)) ?: [], fn (string $c) => preg_match(self::CLASS_PATTERN, $c) === 1);

        return $kept === [] ? null : implode(' ', array_unique($kept));
    }
}
