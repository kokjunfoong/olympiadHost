<?php

namespace App\Support;

/** Font setup shared by the dompdf templates: DejaVu Sans has no CJK glyphs, so zh_CN PDFs use a bundled fallback font. */
final class PdfFont
{
    private const FILE = 'fonts/DroidSansFallbackSubset.ttf';

    public static function needsCjk(): bool
    {
        return app()->getLocale() === 'zh_CN';
    }

    public static function fontFace(): string
    {
        if (! self::needsCjk()) {
            return '';
        }

        \Illuminate\Support\Facades\File::ensureDirectoryExists(storage_path('fonts'));

        return "@font-face { font-family: 'OlymCjk'; font-style: normal; font-weight: normal; src: url('".resource_path(self::FILE)."') format('truetype'); }\n"
            ."@font-face { font-family: 'OlymCjk'; font-style: normal; font-weight: bold; src: url('".resource_path(self::FILE)."') format('truetype'); }";
    }

    public static function family(): string
    {
        return self::needsCjk() ? "'OlymCjk', 'DejaVu Sans', sans-serif" : "'DejaVu Sans', Arial, sans-serif";
    }
}
