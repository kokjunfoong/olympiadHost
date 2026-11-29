<?php

namespace Database\Seeders\Demo;

/**
 * Builds the question and front-page HTML of the demo olympiad from the data files, one language at a time.
 * Formulas ({placeholders}), numbers and tables live once in the shared part of a question, so they are
 * identical in every language; only the sentences differ. Only tags that RichText::clean keeps are produced.
 */
final class DemoHtml
{
    public const LANGS = ['en', 'fr', 'ms', 'zh', 'es', 'ja'];

    /** @var array<string, array<string, mixed>>|null */
    private static ?array $labels = null;

    /** @return array<string, mixed> */
    public static function labels(string $lang): array
    {
        self::$labels ??= (require __DIR__.'/Data/labels.php') + ['ja' => (require __DIR__.'/Data/ja.php')['labels']];

        return self::$labels[$lang];
    }

    /** Italic, except in Chinese and Japanese: the bundled CJK fonts have no italic face and would print empty boxes. */
    private static function em(string $text, string $lang): string
    {
        return in_array($lang, ['zh', 'ja'], true) ? $text : '<em>'.$text.'</em>';
    }

    /** @param array<string, mixed> $q */
    public static function question(array $q, string $lang, bool $partial = false): string
    {
        $t = $q['tr'][$lang];
        $L = self::labels($lang);
        $f = $q['f'] ?? [];
        $sub = fn (string $s): string => strtr($s, array_combine(array_map(fn ($k) => '{'.$k.'}', array_keys($f)), array_values($f)) ?: []);
        $eq = fn ($key): string => isset($q['eq'][$key]) ? '<blockquote><p>'.$sub($q['eq'][$key]).'</p></blockquote>' : '';

        $html = '<p>'.$sub($t['i']).'</p>'.$eq('i');
        if ($partial) {
            return $html;
        }

        if (! empty($q['const'])) {
            $items = array_map(fn ($c) => $c[0].' = '.$c[1].' '.$c[2], $q['const']);
            $html .= '<p><strong>'.$L['constants'].'.</strong> '.implode(';&nbsp; ', $items).'</p>';
        }

        $head = array_map(fn ($h) => '<th>'.$sub($h).'</th>', isset($t['lab']) ? array_merge([''], $t['h']) : $t['h']);
        $rows = '';
        foreach ($q['rows'] as $i => $row) {
            $cells = isset($t['lab']) ? array_merge([$t['lab'][$i]], $row) : $row;
            $rows .= '<tr>'.implode('', array_map(fn ($c) => '<td>'.$sub((string) $c).'</td>', $cells)).'</tr>';
        }
        $html .= '<p><strong>'.$L['table'].' 1.</strong> '.$sub($t['cap']).'</p>'
            .'<table><thead><tr>'.implode('', $head).'</tr></thead><tbody>'.$rows.'</tbody></table>';

        foreach ($t['p'] as $i => $text) {
            $marks = $q['marks'][$i];
            $label = $marks === 1 ? $L['marks1'] : sprintf($L['marks'], $marks);
            $html .= '<p><strong>('.chr(97 + $i).')</strong> '.$sub($text).' '.self::em($label, $lang).'</p>'.$eq($i);
        }

        return $html.'<p><strong>'.sprintf($L['total'], array_sum($q['marks'])).'</strong></p>';
    }

    /**
     * The three front pages of a section: cover (titled with the section's name in that language, which
     * the translated PDFs print as the section heading), general instructions, marking scheme.
     *
     * @param  array<string, mixed>  $section
     * @return list<array{title:string,content:string}>
     */
    public static function frontPages(array $section, string $lang): array
    {
        $L = self::labels($lang);
        $total = array_sum(array_map(fn ($q) => array_sum($q['marks']), $section['questions']));
        $name = $section['name'][$lang];
        $duration = sprintf($L['dur'], intdiv($section['minutes'], 60), $section['minutes'] % 60);

        $cover = '<h2>'.$L['olympiad'].'</h2><h3>'.$name.'</h3><table><tbody>'
            .'<tr><th>'.$L['c_date'].'</th><td>'.$L['date'].'</td></tr>'
            .'<tr><th>'.$L['c_dur'].'</th><td>'.$duration.'</td></tr>'
            .'<tr><th>'.$L['c_q'].'</th><td>'.count($section['questions']).'</td></tr>'
            .'<tr><th>'.$L['c_marks'].'</th><td>'.$total.'</td></tr>'
            .'</tbody></table><p>'.self::em($L['c_note'], $lang).'</p>';

        $rules = '<p>'.$L['r_intro'].'</p>'.implode('', array_map(fn ($r, $n) => '<p>'.($n + 1).'. '.$r.'</p>', $L['rules_list'], array_keys($L['rules_list'])));

        $rows = '';
        foreach ($section['questions'] as $i => $q) {
            $rows .= '<tr><td>'.($i + 1).'</td><td>'.$q['tr'][$lang]['t'].'</td><td>'.array_sum($q['marks']).'</td></tr>';
        }
        $rows .= '<tr><th></th><th>'.preg_replace('/\s*[:：].*$/u', '', sprintf($L['total'], 0)).'</th><th>'.$total.'</th></tr>';
        $scheme = '<p>'.$L['s_intro'].'</p><table><thead><tr>'.implode('', array_map(fn ($h) => '<th>'.$h.'</th>', $L['s_head'])).'</tr></thead><tbody>'.$rows.'</tbody></table>'
            .'<ul>'.implode('', array_map(fn ($r) => '<li>'.$r.'</li>', $L['s_list'])).'</ul>';

        return [
            ['title' => $name, 'content' => $cover],
            ['title' => $L['rules'], 'content' => $rules],
            ['title' => $L['scheme'], 'content' => $scheme],
        ];
    }
}
