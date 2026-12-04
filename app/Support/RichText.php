<?php

namespace App\Support;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Allowlist sanitiser for the HTML that CKEditor produces (comments, translations,
 * questions, header/footer). Keeps formatting, lists, tables, links and images
 * from this app's upload folder; drops scripts, event handlers, styles,
 * javascript: URLs and images from any other source.
 */
final class RichText
{
    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        $clean = self::sanitizer()->sanitize($html);

        // An image whose src was dropped would render as a broken box.
        return preg_replace('/<img(?![^>]*\ssrc=)[^>]*>/i', '', $clean) ?? $clean;
    }

    /** Sanitised HTML with uploaded-image URLs turned into file paths, which dompdf cannot load from a root-relative URL. */
    public static function forPdf(?string $html): string
    {
        $prefix = ltrim(UploadedImageSrcSanitizer::PREFIX, '/');

        return preg_replace_callback(
            '#(<img\b[^>]*?\ssrc=")/'.preg_quote($prefix, '#').'#i',
            fn ($m) => $m[1].public_path($prefix),
            self::clean($html)
        ) ?? '';
    }

    private static function sanitizer(): HtmlSanitizer
    {
        return self::$sanitizer ??= new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowMediaSchemes(['http', 'https'])
                ->withAttributeSanitizer(new UploadedImageSrcSanitizer)
                ->withAttributeSanitizer(new RichTextAttributeSanitizer)
                ->allowAttribute('class', '*')
                // No ids from user HTML, so a comment cannot clobber an element the page scripts look up.
                ->dropAttribute('id', '*')
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
                // CKEditor content of a long question can exceed the 20 000 default.
                ->withMaxInputLength(2_000_000)
        );
    }
}
