<?php

namespace App\Console\Commands;

use App\Support\SourceLanguage;
use Illuminate\Console\Command;

class SourceLanguageCommand extends Command
{
    protected $signature = 'olym:source-language {language} {--force : Change it even after sections, questions, translations or glossary terms exist}';

    protected $description = 'Set the language the paper is written in';

    public function handle(): int
    {
        try {
            $language = SourceLanguage::normalize((string) $this->argument('language'));
        } catch (\InvalidArgumentException) {
            $this->error(__('settings.source_language_invalid'));

            return self::FAILURE;
        }
        if (SourceLanguage::locked() && ! $this->option('force')) {
            $this->error(__('settings.source_language_locked'));

            return self::FAILURE;
        }
        try {
            SourceLanguage::change($language, (bool) $this->option('force'));
        } catch (\RuntimeException) {
            $this->error(__('settings.source_language_locked'));

            return self::FAILURE;
        }
        $this->info(__('settings.source_language_set', ['language' => $language]));
        if (($env = SourceLanguage::envMismatch()) !== null) {
            $this->warn(__('settings.source_language_env_differs', ['env' => $env, 'language' => $language]));
        }

        return self::SUCCESS;
    }
}
