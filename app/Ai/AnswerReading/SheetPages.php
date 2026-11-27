<?php

namespace App\Ai\AnswerReading;

use App\Ai\AiImage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Turns a stored answer sheet into page images. The type comes from the file's
 * magic bytes, never its name; PDFs are rendered with poppler (pdfinfo, pdftoppm).
 */
class SheetPages
{
    /**
     * @return list<AiImage>
     *
     * @throws SheetRejected with a message safe to show the examiner
     */
    public function images(string $bytes): array
    {
        $max = (int) config('ai.answer_reading.max_bytes');
        if (strlen($bytes) > $max) {
            throw new SheetRejected('The answer sheet is larger than '.round($max / 1048576, 1).' MB.');
        }

        return match (self::sniff($bytes)) {
            'image/png' => [AiImage::fromBytes($bytes, 'image/png')],
            'image/jpeg' => [AiImage::fromBytes($bytes, 'image/jpeg')],
            'application/pdf' => $this->renderPdf($bytes),
            default => throw new SheetRejected('Only PDF, JPG and PNG answer sheets can be read.'),
        };
    }

    public static function sniff(string $bytes): ?string
    {
        return match (true) {
            str_starts_with($bytes, "\x89PNG\r\n\x1a\n") => 'image/png',
            str_starts_with($bytes, "\xFF\xD8\xFF") => 'image/jpeg',
            str_starts_with($bytes, '%PDF-') => 'application/pdf',
            default => null,
        };
    }

    /** @return list<AiImage> */
    protected function renderPdf(string $bytes): array
    {
        $maxPages = (int) config('ai.answer_reading.max_pages');
        $dir = storage_path('app/answer-reading/'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($dir);
        $pdf = "$dir/sheet.pdf";
        file_put_contents($pdf, $bytes);

        try {
            $info = Process::timeout(20)->run([config('ai.answer_reading.pdfinfo'), $pdf]);
            if (! $info->successful() || ! preg_match('/^Pages:\s+(\d+)/m', $info->output(), $m)) {
                throw new SheetRejected('The PDF could not be opened. Please upload it again.');
            }
            $pages = (int) $m[1];
            if ($pages < 1) {
                throw new SheetRejected('The PDF has no pages.');
            }
            if ($pages > $maxPages) {
                throw new SheetRejected("The PDF has $pages pages; at most $maxPages can be read at once.");
            }

            $render = Process::timeout(60)->run([
                config('ai.answer_reading.pdftoppm'), '-png', '-r', (string) (int) config('ai.answer_reading.dpi'),
                '-f', '1', '-l', (string) $maxPages, $pdf, "$dir/page",
            ]);
            $files = glob("$dir/page*.png") ?: [];
            sort($files, SORT_NATURAL);
            if (! $render->successful() || $files === []) {
                throw new SheetRejected('The PDF pages could not be rendered.');
            }

            return array_map(fn ($f) => AiImage::fromBytes(file_get_contents($f), 'image/png'), $files);
        } finally {
            File::deleteDirectory($dir);
        }
    }
}
