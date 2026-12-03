<?php

namespace App\Support\Glossary;

use App\Models\GlossaryTerm;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Reads and writes the glossary CSV. A spreadsheet must not be able to treat a cell as a formula. */
final class GlossaryCsv
{
    public const MAX_ROWS = 200;

    public const MAX_BYTES = 256 * 1024;

    /**
     * @return list<array{english_term: string, translated_term: string, note: ?string}>
     */
    public static function rows(UploadedFile $file): array
    {
        $size = $file->getSize();
        if ($size === false || $size > self::MAX_BYTES) {
            throw ValidationException::withMessages(['file' => __('translation.glossary_csv_too_big')]);
        }

        $path = $file->getRealPath();
        $handle = $path !== false ? fopen($path, 'rb') : false;
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => __('translation.glossary_csv_unreadable')]);
        }

        try {
            return self::read($handle);
        } finally {
            fclose($handle);
        }
    }

    /** @param  iterable<int, GlossaryTerm>  $terms */
    public static function render(iterable $terms): string
    {
        $out = fopen('php://temp', 'w+');
        if ($out === false) {
            return '';
        }

        try {
            self::put($out, ['english_term', 'translated_term', 'note']);
            foreach ($terms as $term) {
                self::put($out, [
                    self::safe($term->english_term),
                    self::safe($term->translated_term),
                    self::safe((string) $term->note),
                ]);
            }
            rewind($out);
            $csv = stream_get_contents($out);

            return "\xEF\xBB\xBF".(is_string($csv) ? $csv : '');
        } finally {
            fclose($out);
        }
    }

    /** @param  resource  $handle */
    private static function put($handle, array $row): void
    {
        fputcsv($handle, $row, ',', '"', '');
    }

    /** A cell a spreadsheet would run as a formula gets a leading apostrophe. */
    private static function safe(string $cell): string
    {
        return preg_match('/^[=+\-@\t\r]|^\s+[=+\-@]/', $cell) === 1 ? "'".$cell : $cell;
    }

    /** Import drops the one apostrophe export added, so a round trip keeps the cell. */
    private static function plainCell(string $value): string
    {
        $value = trim($value);
        if (strlen($value) > 1 && $value[0] === "'") {
            $rest = substr($value, 1);
            if (preg_match('/^[=+\-@\t\r]|^\s+[=+\-@]/', $rest) === 1) {
                return $rest;
            }
        }

        return $value;
    }

    /**
     * @param  resource  $handle
     * @return list<array{english_term: string, translated_term: string, note: ?string}>
     */
    private static function read($handle): array
    {
        $rows = [];
        $first = true;
        while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
            if ($row === [null] || (count($row) === 1 && trim((string) $row[0]) === '')) {
                continue;
            }
            if ($first) {
                $first = false;
                $row[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $row[0]) ?? (string) $row[0];
                if (mb_strtolower(trim($row[0]), 'UTF-8') === 'english_term') {
                    continue;
                }
            }

            $english = self::plainCell((string) ($row[0] ?? ''));
            $translated = self::plainCell((string) ($row[1] ?? ''));
            $note = self::plainCell((string) ($row[2] ?? ''));
            if ($english === '' && $translated === '' && $note === '') {
                continue;
            }
            if ($english === '' || $translated === ''
                || mb_strlen($english) > 255 || mb_strlen($translated) > 255 || mb_strlen($note) > 2000
                || ! mb_check_encoding($english, 'UTF-8') || ! mb_check_encoding($translated, 'UTF-8') || ! mb_check_encoding($note, 'UTF-8')) {
                throw ValidationException::withMessages(['file' => $english === '' || $translated === ''
                    ? __('translation.glossary_csv_empty_term')
                    : __('translation.glossary_csv_unreadable')]);
            }

            $rows[] = [
                'english_term' => $english,
                'translated_term' => $translated,
                'note' => $note === '' ? null : $note,
            ];
            if (count($rows) > self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => __('translation.glossary_csv_too_many')]);
            }
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('translation.glossary_csv_empty')]);
        }

        return $rows;
    }
}
