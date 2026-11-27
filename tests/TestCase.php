<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;

abstract class TestCase extends BaseTestCase
{
    use CreatesApplication;

    private ?string $publicDir = null;

    /** Generated PDFs land in public_path('pdfs'); a private copy per test keeps parallel workers from deleting each other's files. */
    protected function setUp(): void
    {
        parent::setUp();

        $this->publicDir = sys_get_temp_dir().'/olym-public-'.bin2hex(random_bytes(6));
        File::ensureDirectoryExists($this->publicDir.'/pdfs');
        foreach (['build', 'storage'] as $link) {
            if (file_exists(base_path("public/$link"))) {
                symlink(base_path("public/$link"), "{$this->publicDir}/$link");
            }
        }
        $this->app->usePublicPath($this->publicDir);
        config(['filesystems.disks.private_pdfs.root' => $this->publicDir.'-private']);
    }

    protected function tearDown(): void
    {
        if ($this->publicDir !== null) {
            File::deleteDirectory($this->publicDir);
            File::deleteDirectory($this->publicDir.'-private');
        }

        parent::tearDown();
    }
}
