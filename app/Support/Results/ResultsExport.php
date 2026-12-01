<?php

namespace App\Support\Results;

use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Turns a ResultsBoard into a CSV or XLSX; every text cell is made safe for spreadsheets. */
final class ResultsExport
{
    /** A cell a spreadsheet would run as a formula gets a leading apostrophe. */
    public static function safe(?string $cell): string
    {
        $cell = (string) $cell;

        return preg_match('/^[=+\-@\t\r]|^\s+[=+\-@]/', $cell) ? "'".$cell : $cell;
    }

    /** Header and body rows shared by every export format; text cells are raw, each format guards them itself. */
    private static function table(array $board): array
    {
        $scored = array_values(array_filter($board['sections'], fn ($s) => in_array($s['id'], $board['scored'], true)));
        $rows = [array_merge(['Rank', 'Student', 'Serial', 'Delegation'], array_column($scored, 'title'), ['Total', 'Percent', 'Medal', 'Status'])];
        foreach ($board['rows'] as $r) {
            $rows[] = array_merge(
                [$r['rank'], $r['name'], $r['serial'], $r['delegation']],
                array_map(fn ($s) => $r['sections'][$s['id']]['marks'], $scored),
                [$r['total'], $r['percent'], $r['medal'], $r['provisional'] ? 'provisional' : 'final'],
            );
        }

        return $rows;
    }

    public static function csv(array $board): string
    {
        $out = fopen('php://temp', 'w+');
        foreach (self::table($board) as $i => $row) {
            fputcsv($out, array_map(fn ($c) => is_string($c) || $c === null ? self::safe($c) : $c, $row), ',', '"', '');
        }
        rewind($out);

        return "\xEF\xBB\xBF".stream_get_contents($out);
    }

    /** XLSX bytes; text goes in as inline-string cells, which a spreadsheet never evaluates, numbers stay numbers. */
    public static function xlsx(array $board): string
    {
        $path = tempnam(sys_get_temp_dir(), 'results');
        try {
            $writer = new Writer;
            $writer->openToFile($path);
            foreach (self::table($board) as $row) {
                $writer->addRow(new Row(array_map(
                    fn ($c) => is_int($c) || is_float($c) ? Cell::fromValue($c) : new StringCell((string) $c, null),
                    $row,
                )));
            }
            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }
}
