<?php

namespace App\Support\Simulation;

use FPDF;

/** Real, parseable answer-sheet files for the simulation and the tests: a PDF, and photos with or without GPS EXIF. */
final class SheetFiles
{
    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAYEBQYFBAYGBQYHBwYIChAKCgkJChQODwwQFxQYGBcUFhYaHSUfGhsjHBYWICwgIyYnKSopGR8tMC0oMCUoKSj/wAALCAA8ACgBAREA/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/9oACAEBAAA/AO78f+MtP8D6NDqWrQ3c0Etwtuq2yqzbirNk7mUYwh7+lcB/w0N4T/6B+u/9+Iv/AI7R/wANDeE/+gfrv/fiL/47R/w0N4T/AOgfrv8A34i/+O13/gDxlp/jjRptS0mG7hgiuGt2W5VVbcFVsjazDGHHf1ql8VPBP/Ce+HrfS/7Q+weTdLc+b5Pm5wjrtxuX+/nOe1eWf8M3f9TV/wCU7/7bR/wzd/1NX/lO/wDttH/DN3/U1f8AlO/+216n8K/BP/CBeHrjS/7Q+3+ddNc+b5PlYyiLtxub+5nOe9dlRRRRRRRRRRRRRRRRRRRRRRRRRRRRRX//2Q==';

    public static function pdf(string $text = 'answers', int $pages = 1): string
    {
        $pdf = new FPDF;
        for ($i = 1; $i <= $pages; $i++) {
            $pdf->AddPage();
            $pdf->SetFont('Helvetica', '', 12);
            $pdf->Cell(0, 10, "$text page $i");
        }

        return $pdf->Output('S');
    }

    public static function png(int $w = 60, int $h = 80, int $shade = 200): string
    {
        $im = self::canvas($w, $h, $shade);
        ob_start();
        imagepng($im);

        return ob_get_clean();
    }

    /**
     * A 40x60 grey JPEG (the PHP build may have no JPEG encoder, so it is stored, not drawn).
     * $orientation is the EXIF value (1 upright, 6 a quarter turn); $gps adds a location.
     */
    public static function jpeg(bool $gps = false, ?int $orientation = null): string
    {
        $jpeg = base64_decode(self::JPEG);

        return $gps || $orientation !== null ? self::withExif($jpeg, $gps, $orientation ?? 1) : $jpeg;
    }

    private static function canvas(int $w, int $h, int $shade): \GdImage
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, imagecolorallocate($im, $shade, $shade, $shade));
        imagefilledrectangle($im, 5, 5, $w - 6, 15, imagecolorallocate($im, 0, 0, 0));

        return $im;
    }

    private static function withExif(string $jpeg, bool $gps, int $orientation): string
    {
        $entries = [pack('vvVv', 0x0112, 3, 1, $orientation).pack('v', 0)];
        $ifd0Size = 2 + 12 * ($gps ? 2 : 1) + 4;
        $gpsOffset = 8 + $ifd0Size;
        $ifd0 = pack('v', count($entries) + ($gps ? 1 : 0)).$entries[0];
        if ($gps) {
            $ifd0 .= pack('vvVV', 0x8825, 4, 1, $gpsOffset);
        }
        $ifd0 .= pack('V', 0);

        $tiff = "II*\0".pack('V', 8).$ifd0;
        if ($gps) {
            $dataOffset = $gpsOffset + 2 + 12 * 2 + 4;
            $tiff .= pack('v', 2)
                .pack('vvV', 0x0001, 2, 2)."N\0\0\0"
                .pack('vvVV', 0x0002, 5, 3, $dataOffset)
                .pack('V', 0)
                .pack('VVVVVV', 3, 1, 8, 1, 0, 1);
            $tiff .= pack('VV', 0, 1);
        }
        $app1 = "Exif\0\0".$tiff;

        return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
    }
}
