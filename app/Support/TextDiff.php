<?php

namespace App\Support;

/**
 * Line diff of two texts for changelog views. Everything it returns is plain text;
 * views must print it escaped.
 */
final class TextDiff
{
    private const MAX_LINES = 1500;

    /** HTML (already sanitised or not) to plain text lines; block tags and br become line breaks. */
    public static function htmlToLines(?string $html): array
    {
        if ($html === null || trim($html) === '') {
            return [];
        }

        $text = preg_replace('~<\s*br\s*/?\s*>~i', "\n", $html);
        $text = preg_replace('~</?\s*(p|div|li|ul|ol|h[1-6]|tr|table|blockquote|pre|figure|section)\b[^>]*>~i', "\n", $text);
        $text = preg_replace('~</\s*t[dh]\s*>~i', "\t", $text);
        $text = preg_replace('~<(script|style)\b.*?</\1\s*>~is', '', $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $text);

        $lines = [];
        foreach (explode("\n", $text) as $line) {
            $line = trim(preg_replace('/[ \t]+/', ' ', $line));
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }

    /**
     * Rows of ['type' => same|add|del, 'text' => string, 'segments' => ?array].
     * Segments (only on changed lines that pair up) are [['text' => string, 'changed' => bool], ...].
     */
    public static function diffLines(array $old, array $new): array
    {
        $old = array_values($old);
        $new = array_values($new);
        $n = count($old);
        $m = count($new);

        if ($n > self::MAX_LINES || $m > self::MAX_LINES) {
            $rows = [];
            foreach ($old as $l) {
                $rows[] = ['type' => 'del', 'text' => $l, 'segments' => null];
            }
            foreach ($new as $l) {
                $rows[] = ['type' => 'add', 'text' => $l, 'segments' => null];
            }

            return $rows;
        }

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $old[$i] === $new[$j]
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $rows = [];
        $i = $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $old[$i] === $new[$j]) {
                $rows[] = ['type' => 'same', 'text' => $old[$i], 'segments' => null];
                $i++;
                $j++;
            } elseif ($i < $n && ($j >= $m || $lcs[$i + 1][$j] >= $lcs[$i][$j + 1])) {
                $rows[] = ['type' => 'del', 'text' => $old[$i], 'segments' => null];
                $i++;
            } else {
                $rows[] = ['type' => 'add', 'text' => $new[$j], 'segments' => null];
                $j++;
            }
        }

        return self::markWords($rows);
    }

    /** Full result: rows (context collapsed), counts and whether anything changed. */
    public static function diffHtml(?string $oldHtml, ?string $newHtml, int $context = 2): array
    {
        return self::diffText(self::htmlToLines($oldHtml), self::htmlToLines($newHtml), $context);
    }

    public static function diffText(array $oldLines, array $newLines, int $context = 2): array
    {
        $rows = self::diffLines($oldLines, $newLines);
        $added = count(array_filter($rows, fn ($r) => $r['type'] === 'add'));
        $removed = count(array_filter($rows, fn ($r) => $r['type'] === 'del'));

        return [
            'rows' => self::collapse($rows, $context),
            'added' => $added,
            'removed' => $removed,
            'changed' => $added + $removed > 0,
        ];
    }

    public static function collapse(array $rows, int $context = 2): array
    {
        $count = count($rows);
        $keep = array_fill(0, $count, false);
        foreach ($rows as $idx => $row) {
            if ($row['type'] !== 'same') {
                for ($k = max(0, $idx - $context); $k <= min($count - 1, $idx + $context); $k++) {
                    $keep[$k] = true;
                }
            }
        }

        $out = [];
        $skipped = 0;
        foreach ($rows as $idx => $row) {
            if ($keep[$idx]) {
                if ($skipped > 0) {
                    $out[] = ['type' => 'skip', 'text' => $skipped, 'segments' => null];
                    $skipped = 0;
                }
                $out[] = $row;
            } else {
                $skipped++;
            }
        }
        if ($skipped > 0) {
            $out[] = ['type' => 'skip', 'text' => $skipped, 'segments' => null];
        }

        return $out;
    }

    private static function markWords(array $rows): array
    {
        $count = count($rows);
        $i = 0;
        while ($i < $count) {
            if ($rows[$i]['type'] === 'same') {
                $i++;

                continue;
            }
            $start = $i;
            while ($i < $count && $rows[$i]['type'] === 'del') {
                $i++;
            }
            $delEnd = $i;
            while ($i < $count && $rows[$i]['type'] === 'add') {
                $i++;
            }
            $pairs = min($delEnd - $start, $i - $delEnd);
            for ($p = 0; $p < $pairs; $p++) {
                [$a, $b] = self::wordSegments($rows[$start + $p]['text'], $rows[$delEnd + $p]['text']);
                $rows[$start + $p]['segments'] = $a;
                $rows[$delEnd + $p]['segments'] = $b;
            }
            if ($i === $start) {
                $i++;
            }
        }

        return $rows;
    }

    private static function wordSegments(string $old, string $new): array
    {
        $a = preg_split('/(\s+)/u', $old, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $b = preg_split('/(\s+)/u', $new, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
        $n = count($a);
        $m = count($b);
        if ($n > 300 || $m > 300) {
            return [null, null];
        }

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j] ? $lcs[$i + 1][$j + 1] + 1 : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $segA = $segB = [];
        $i = $j = 0;
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                self::push($segA, $a[$i], false);
                self::push($segB, $b[$j], false);
                $i++;
                $j++;
            } elseif ($i < $n && ($j >= $m || $lcs[$i + 1][$j] >= $lcs[$i][$j + 1])) {
                self::push($segA, $a[$i], true);
                $i++;
            } else {
                self::push($segB, $b[$j], true);
                $j++;
            }
        }

        return [$segA, $segB];
    }

    private static function push(array &$segments, string $text, bool $changed): void
    {
        $last = count($segments) - 1;
        if ($last >= 0 && $segments[$last]['changed'] === $changed) {
            $segments[$last]['text'] .= $text;
        } else {
            $segments[] = ['text' => $text, 'changed' => $changed];
        }
    }
}
