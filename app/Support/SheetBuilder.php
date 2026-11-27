<?php

namespace App\Support;

use App\Ai\AnswerReading\SheetPages;
use App\Ai\AnswerReading\SheetRejected;
use FPDF;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\Exception\ExceptionInterface;

/**
 * Turns an uploaded answer sheet into the one PDF that is stored: a single PDF is
 * checked and kept; photos (JPEG/PNG, in the order given) are stripped of all metadata
 * (GPS, camera, thumbnails) and placed one per page, rotated as their EXIF orientation says. Types come from magic
 * bytes, never from the client's name or content type.
 */
class SheetBuilder
{
    /**
     * @param  list<string>  $files  raw bytes of each upload, in page order
     * @return array{bytes: string, pages: int}
     *
     * @throws SheetRejected with a message safe to show the examiner
     */
    public function build(array $files): array
    {
        $maxPages = (int) config('submissions.max_pages');
        if ($files === []) {
            throw new SheetRejected('No file was uploaded.');
        }
        $types = array_map(SheetPages::sniff(...), $files);

        if (in_array(null, $types, true)) {
            throw new SheetRejected('Only PDF, JPG and PNG files are accepted.');
        }
        if (in_array('application/pdf', $types, true)) {
            if (count($files) > 1) {
                throw new SheetRejected('Upload either one PDF or a set of photos, not both.');
            }

            return ['bytes' => $files[0], 'pages' => $this->pdfPages($files[0], $maxPages)];
        }
        if (count($files) > $maxPages) {
            throw new SheetRejected("At most $maxPages photos can be uploaded for one sheet.");
        }

        return $this->imagesToPdf($files);
    }

    private function pdfPages(string $bytes, int $maxPages): int
    {
        $dir = storage_path('app/answer-reading/'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($dir);
        file_put_contents("$dir/sheet.pdf", $bytes);

        try {
            $info = Process::timeout(20)->run([config('ai.answer_reading.pdfinfo'), "$dir/sheet.pdf"]);
            if (! $info->successful() || ! preg_match('/^Pages:\s+(\d+)/m', $info->output(), $m) || (int) $m[1] < 1) {
                throw new SheetRejected('The PDF could not be opened. Please check the file and upload it again.');
            }
            if ((int) $m[1] > $maxPages) {
                throw new SheetRejected("The PDF has {$m[1]} pages; at most $maxPages are accepted.");
            }

            return (int) $m[1];
        } catch (ExceptionInterface|\Illuminate\Process\Exceptions\ProcessFailedException) {
            throw new SheetRejected('The PDF could not be checked right now. Please try again later.');
        } finally {
            File::deleteDirectory($dir);
        }
    }

    /** @param list<string> $files */
    private function imagesToPdf(array $files): array
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);
        $tmp = [];

        try {
            foreach ($files as $bytes) {
                $clean = SheetPages::sniff($bytes) === 'image/jpeg' ? $this->cleanJpeg($bytes) : $this->cleanPng($bytes);
                $path = tempnam(sys_get_temp_dir(), 'sheet');
                $tmp[] = $path;
                file_put_contents($path, $clean['bytes']);

                $landscape = $clean['width'] > $clean['height'];
                $pageW = $landscape ? 297 : 210;
                $pageH = $landscape ? 210 : 297;
                $scale = min($pageW / $clean['width'], $pageH / $clean['height']);
                $w = $clean['width'] * $scale;
                $h = $clean['height'] * $scale;

                $pdf->AddPage($landscape ? 'L' : 'P', 'A4', $clean['rotate']);
                $pdf->Image($path, ($pageW - $w) / 2, ($pageH - $h) / 2, $w, $h, $clean['type']);
            }

            return ['bytes' => $pdf->Output('S'), 'pages' => count($files)];
        } finally {
            array_map(@unlink(...), $tmp);
        }
    }

    private function checkedSize(string $bytes): array
    {
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1) {
            throw new SheetRejected('One of the photos is damaged or is not a real image.');
        }
        if ((int) config('submissions.max_pixels') < $size[0] * $size[1]) {
            throw new SheetRejected('One of the photos has too many pixels to process.');
        }

        return [$size[0], $size[1]];
    }

    /**
     * Metadata is removed without decoding: only the segments that draw the picture
     * (quantisation and Huffman tables, frame, scan data, restart interval, Adobe colour
     * flag) are copied, so EXIF/GPS, thumbnails, comments, ICC and anything after the end
     * marker are gone. The EXIF orientation is read first and kept as a page rotation.
     *
     * @return array{bytes: string, width: int, height: int, type: string, rotate: int}
     */
    private function cleanJpeg(string $bytes): array
    {
        [$width, $height] = $this->checkedSize($bytes);
        $broken = new SheetRejected('One of the photos is damaged or is not a real image.');

        $rotate = 0;
        if (function_exists('exif_read_data')) {
            $stream = fopen('php://memory', 'r+');
            fwrite($stream, $bytes);
            rewind($stream);
            $rotate = match (@exif_read_data($stream)['Orientation'] ?? 1) {
                3 => 180, 6 => 90, 8 => 270, default => 0,
            };
            fclose($stream);
        }

        $len = strlen($bytes);
        $out = "\xFF\xD8";
        $pos = 2;
        $sawScan = false;
        while ($pos + 2 <= $len) {
            if ($bytes[$pos] !== "\xFF") {
                throw $broken;
            }
            $marker = ord($bytes[$pos + 1]);
            if ($marker === 0xFF) {
                $pos++;

                continue;
            }
            if ($marker === 0xD9) {
                if (! $sawScan) {
                    throw $broken;
                }

                return ['bytes' => $out."\xFF\xD9", 'width' => $width, 'height' => $height, 'type' => 'JPG', 'rotate' => $rotate];
            }
            if ($pos + 4 > $len) {
                throw $broken;
            }
            $segLen = unpack('n', substr($bytes, $pos + 2, 2))[1];
            if ($segLen < 2 || $pos + 2 + $segLen > $len) {
                throw $broken;
            }
            $segment = substr($bytes, $pos, 2 + $segLen);
            $pos += 2 + $segLen;

            $drop = ($marker >= 0xE0 && $marker <= 0xEF && $marker !== 0xEE) || $marker === 0xFE;
            if (! $drop) {
                $out .= $segment;
            }
            if ($marker === 0xDA) {
                $sawScan = true;
                $start = $pos;
                while ($pos + 1 < $len && ! ($bytes[$pos] === "\xFF" && $bytes[$pos + 1] !== "\x00" && ($bytes[$pos + 1] < "\xD0" || $bytes[$pos + 1] > "\xD7"))) {
                    $pos++;
                }
                $out .= substr($bytes, $start, $pos - $start);
            }
        }

        throw $broken;
    }

    /**
     * Decoded, shrunk, flattened onto white and written again as a plain PNG, which carries no text chunks or alpha.
     *
     * @return array{bytes: string, width: int, height: int, type: string, rotate: int}
     */
    private function cleanPng(string $bytes): array
    {
        $this->checkedSize($bytes);
        $image = @imagecreatefromstring($bytes);
        if ($image === false) {
            throw new SheetRejected('One of the photos is damaged or is not a real image.');
        }

        $w = imagesx($image);
        $h = imagesy($image);
        $edge = (int) config('submissions.max_edge');
        if (max($w, $h) > $edge) {
            $scale = $edge / max($w, $h);
            $image = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
            $w = imagesx($image);
            $h = imagesy($image);
        }

        $flat = imagecreatetruecolor($w, $h);
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255));
        imagecopy($flat, $image, 0, 0, 0, 0, $w, $h);

        ob_start();
        imagepng($flat, null, 6);

        return ['bytes' => ob_get_clean(), 'width' => $w, 'height' => $h, 'type' => 'PNG', 'rotate' => 0];
    }
}
