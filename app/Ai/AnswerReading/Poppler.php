<?php

namespace App\Ai\AnswerReading;

use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ExceptionInterface;

/**
 * Runs poppler (pdfinfo, pdftoppm) on an uploaded PDF without letting a hostile file exhaust the
 * server: pages larger than config('ai.answer_reading.max_page_points') are refused before
 * rendering, pages are rendered to a fixed pixel size, and every run has an address-space cap.
 */
final class Poppler
{
    /**
     * Number of pages after checking count and page sizes.
     *
     * @throws SheetRejected
     * @throws ExceptionInterface when pdfinfo cannot be started or times out
     */
    public static function checkedPages(string $pdf, int $maxPages): int
    {
        $info = Process::timeout(self::timeout())->run(self::capped([config('ai.answer_reading.pdfinfo'), '-f', '1', '-l', (string) $maxPages, $pdf]));
        if (! $info->successful() || ! preg_match('/^Pages:\s+(\d+)/m', $info->output(), $m) || (int) $m[1] < 1) {
            throw new SheetRejected('The PDF could not be opened. Please check the file and upload it again.');
        }
        $pages = (int) $m[1];
        if ($pages > $maxPages) {
            throw new SheetRejected("The PDF has $pages pages; at most $maxPages are accepted.");
        }

        $sizes = self::pageSizes($info->output());
        $limit = (float) config('ai.answer_reading.max_page_points', 1300);
        if (count($sizes) < $pages) {
            throw new SheetRejected('The PDF page sizes could not be read. Please export it again as a normal PDF.');
        }
        foreach ($sizes as $n => [$w, $h]) {
            if ($w > $limit || $h > $limit) {
                throw new SheetRejected("Page $n of the PDF is larger than A3. Please scan or export the sheet at A4 or A3.");
            }
        }

        return $pages;
    }

    /**
     * Page number => [width, height] in points, from `pdfinfo -f 1 -l N` output; lines that do
     * not parse are left out, so a missing or odd size makes the caller refuse the file.
     *
     * @return array<int, array{0: float, 1: float}>
     */
    public static function pageSizes(string $output): array
    {
        $sizes = [];
        preg_match_all('/^Page\s+(\d+)\s+size:\s+([0-9]+(?:\.[0-9]+)?)\s+x\s+([0-9]+(?:\.[0-9]+)?)\s+pts/m', $output, $all, PREG_SET_ORDER);
        foreach ($all as $m) {
            $sizes[(int) $m[1]] = [(float) $m[2], (float) $m[3]];
        }
        if ($sizes === [] && preg_match('/^Page size:\s+([0-9]+(?:\.[0-9]+)?)\s+x\s+([0-9]+(?:\.[0-9]+)?)\s+pts/m', $output, $m)) {
            $sizes[1] = [(float) $m[1], (float) $m[2]];
        }

        return $sizes;
    }

    /** pdftoppm arguments that render pages 1..$maxPages to PNGs whose long side is config('ai.answer_reading.render_px'). */
    public static function renderCommand(string $pdf, int $maxPages, string $prefix): array
    {
        return self::capped([
            config('ai.answer_reading.pdftoppm'), '-png', '-scale-to', (string) max(100, (int) config('ai.answer_reading.render_px', 2000)),
            '-f', '1', '-l', (string) $maxPages, $pdf, $prefix,
        ]);
    }

    /**
     * Prefixes the command with an address-space cap of config('ai.answer_reading.poppler_memory_bytes'):
     * util-linux prlimit when installed, else a bash ulimit -v wrapper; 0 turns the cap off.
     *
     * @param  list<string>  $command
     * @return list<string>
     */
    public static function capped(array $command): array
    {
        $bytes = (int) config('ai.answer_reading.poppler_memory_bytes', 0);
        if ($bytes <= 0) {
            return $command;
        }
        $prlimit = (string) config('ai.answer_reading.prlimit', '/usr/bin/prlimit');
        if ($prlimit !== '' && is_executable($prlimit)) {
            return [$prlimit, "--as=$bytes", '--', ...$command];
        }

        return ['bash', '-c', 'ulimit -v '.intdiv($bytes, 1024).' && exec "$@"', 'poppler', ...$command];
    }

    /** Seconds one poppler run may take; pdfinfo plus pdftoppm stay below the request's time limit. */
    public static function timeout(): int
    {
        return max(1, (int) config('ai.answer_reading.poppler_timeout', 20));
    }
}
