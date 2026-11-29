<?php

namespace App\Support;

use Illuminate\Support\Facades\File;

/**
 * Font setup shared by the dompdf templates. DejaVu Sans has no CJK glyphs, so the font follows the text
 * that is printed, never the viewer's locale: kana selects the bundled Noto Sans JP, other CJK ideographs, CJK
 * punctuation and Hangul the smaller GB2312 fallback (Hangul has no glyphs in either), everything else DejaVu Sans.
 * Ranges are explicit because PCRE's \p{Hiragana} also matches the shared CJK punctuation.
 */
final class PdfFont
{
    public const LATIN = 'latin';

    public const CHINESE = 'zh';

    public const JAPANESE = 'ja';

    private const FONTS = [
        self::CHINESE => ['OlymCjk', 'fonts/DroidSansFallbackSubset.ttf'],
        self::JAPANESE => ['OlymJp', 'fonts/NotoSansJP-Regular.ttf'],
    ];

    /** The script of everything given (strings, or arrays and objects that are flattened to their text). */
    public static function detect(mixed ...$parts): string
    {
        $text = implode("\n", array_map(fn ($p) => is_string($p) ? $p : (string) json_encode($p, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), $parts));

        if (preg_match('/[\x{3041}-\x{3096}\x{309D}-\x{309F}\x{30A1}-\x{30FA}\x{30FD}\x{30FF}\x{31F0}-\x{31FF}\x{FF66}-\x{FF9D}]/u', $text)) {
            return self::JAPANESE;
        }

        return preg_match('/[\x{3001}-\x{303F}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}\x{F900}-\x{FAFF}\x{FF01}-\x{FF60}\x{1100}-\x{11FF}\x{3130}-\x{318F}\x{AC00}-\x{D7AF}]/u', $text) ? self::CHINESE : self::LATIN;
    }

    public static function fontFace(string $script = self::LATIN): string
    {
        if (! isset(self::FONTS[$script])) {
            return '';
        }

        File::ensureDirectoryExists(storage_path('fonts'));
        [$family, $file] = self::FONTS[$script];
        $url = resource_path($file);

        return "@font-face { font-family: '$family'; font-style: normal; font-weight: normal; src: url('$url') format('truetype'); }\n"
            ."@font-face { font-family: '$family'; font-style: normal; font-weight: bold; src: url('$url') format('truetype'); }";
    }

    public static function family(string $script = self::LATIN): string
    {
        return isset(self::FONTS[$script]) ? "'".self::FONTS[$script][0]."', 'DejaVu Sans', sans-serif" : "'DejaVu Sans', Arial, sans-serif";
    }
}
