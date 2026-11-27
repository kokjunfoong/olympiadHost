<?php

use App\Support\TranslationPdf;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/** Translation draft PDFs used to sit under public/ where nginx served them to anyone; move them to the private disk. */
return new class extends Migration
{
    public function up(): void
    {
        $this->move(public_path('pdfs/questions_translated'), fn (string $rel, string $from) => Storage::disk(TranslationPdf::DISK)->put($rel, File::get($from)));
    }

    public function down(): void
    {
        $disk = Storage::disk(TranslationPdf::DISK);
        foreach ($disk->files('pdfs/questions_translated') as $rel) {
            File::ensureDirectoryExists(public_path('pdfs/questions_translated'));
            File::put(public_path($rel), $disk->get($rel));
            $disk->delete($rel);
        }
    }

    /** Copies each file, checks the copy byte-for-byte, and only then deletes the public original. */
    private function move(string $dir, callable $put): void
    {
        if (! File::isDirectory($dir)) {
            return;
        }
        foreach (File::files($dir) as $file) {
            $rel = 'pdfs/questions_translated/'.$file->getFilename();
            $put($rel, $file->getPathname());
            if (Storage::disk(TranslationPdf::DISK)->size($rel) === $file->getSize()) {
                File::delete($file->getPathname());
            }
        }
    }
};
