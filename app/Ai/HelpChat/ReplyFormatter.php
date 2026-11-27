<?php

namespace App\Ai\HelpChat;

/**
 * Model output to HTML: everything is escaped first, then only **bold**, `code`
 * and [label](/same-site/path) links are turned back into tags.
 */
final class ReplyFormatter
{
    public static function toHtml(string $text): string
    {
        $html = e($text);
        $html = preg_replace('/`([^`\n]+)`/', '<code>$1</code>', $html);
        $html = preg_replace('/\*\*([^*\n]+)\*\*/', '<strong>$1</strong>', $html);
        $html = preg_replace_callback('/\[([^\]\n]+)\]\(([^)\s]+)\)/', fn ($m) => self::link($m[1], $m[2]), $html);

        return nl2br($html, false);
    }

    /** $label and $escapedUrl are already escaped; anything off-site keeps only its label. */
    private static function link(string $label, string $escapedUrl): string
    {
        $url = html_entity_decode($escapedUrl, ENT_QUOTES | ENT_HTML5);
        $base = rtrim((string) config('app.url'), '/');
        if ($base !== '' && str_starts_with($url, $base.'/')) {
            $url = substr($url, strlen($base));
        }

        if (! preg_match('#^/(?![/\\\\])[A-Za-z0-9/_\-.~%?=&]*$#', $url)) {
            return $label;
        }

        return '<a href="'.e($url).'" class="underline text-indigo-600">'.$label.'</a>';
    }
}
