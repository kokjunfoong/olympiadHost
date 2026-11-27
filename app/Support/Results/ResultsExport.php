<?php

namespace App\Support\Results;

/** Turns a ResultsBoard into a CSV; every text cell is made safe for spreadsheets. */
final class ResultsExport
{
    /** A cell a spreadsheet would run as a formula gets a leading apostrophe. */
    public static function safe(?string $cell): string
    {
        $cell = (string) $cell;

        return preg_match('/^[=+\-@\t\r]|^\s+[=+\-@]/', $cell) ? "'".$cell : $cell;
    }

    public static function csv(array $board): string
    {
        $scored = array_values(array_filter($board['sections'], fn ($s) => in_array($s['id'], $board['scored'], true)));
        $out = fopen('php://temp', 'w+');
        fputcsv($out, array_map([self::class, 'safe'], array_merge(['Rank', 'Student', 'Serial', 'Delegation'], array_column($scored, 'title'), ['Total', 'Percent', 'Medal', 'Status'])), ',', '"', '');

        foreach ($board['rows'] as $r) {
            $cells = array_map(fn ($s) => $r['sections'][$s['id']]['marks'], $scored);
            fputcsv($out, array_merge(
                [$r['rank'], self::safe($r['name']), self::safe($r['serial']), self::safe($r['delegation'])],
                $cells,
                [$r['total'], $r['percent'], self::safe($r['medal']), $r['provisional'] ? 'provisional' : 'final'],
            ), ',', '"', '');
        }
        rewind($out);

        return "\xEF\xBB\xBF".stream_get_contents($out);
    }
}
