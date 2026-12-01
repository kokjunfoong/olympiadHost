<?php

use App\Support\RichText;
use App\Support\UploadedImageSrcSanitizer;

test('rich text keeps only images from the app upload folder', function (string $html, bool $kept) {
    $html = str_replace('APP/', rtrim(config('app.url'), '/').'/', $html);
    $out = RichText::clean($html);
    expect(str_contains($out, 'src='))->toBe($kept, $html.' => '.$out);
})->with([
    'bare x' => ['<img src=x>', false],
    'other host' => ['<img src="https://evil.example/storage/uploads/a.png">', false],
    'protocol relative' => ['<img src="//evil.example/storage/uploads/a.png">', false],
    'data uri' => ['<img src="data:image/png;base64,AAAA">', false],
    'other relative path' => ['<img src="/logout">', false],
    'dot dot' => ['<img src="/storage/uploads/../../x.png">', false],
    'userinfo' => ['<img src="http://localhost@evil.example/storage/uploads/a.png">', false],
    'relative upload' => ['<img src="/storage/uploads/a.png">', true],
    'app url upload' => ['<img src="APP/storage/uploads/a.png">', true],
]);

test('rich text drops srcset and keeps text and links', function () {
    $out = RichText::clean('<p>hi <a href="https://example.org">l</a><img src="/storage/uploads/a.png" srcset="https://evil.example/a.png 2x"></p>');
    expect($out)->toContain('hi')->toContain('href="https://example.org"')
        ->toContain('src="/storage/uploads/a.png"')->not->toContain('srcset')->not->toContain('evil');
});

test('auth forms post with a csrf token', function (string $url, string $action) {
    $html = $this->get($url)->assertOk()->getContent();
    expect($html)->toMatch('/<form method="POST" wire:submit="'.$action.'"/');
    expect($html)->not->toMatch('/<form(?![^>]*method="POST")[^>]*wire:submit/');
    expect($html)->toContain('name="_token"');
})->with([
    'login' => ['/login', 'login'],
    'forgot' => ['/forgot-password', 'sendPasswordResetLink'],
    'reset' => ['/reset-password/abc', 'resetPassword'],
]);

it('rejects upload paths that climb out of the upload folder, plain or percent-encoded', function (string $src) {
    expect(UploadedImageSrcSanitizer::isAllowed($src))->toBeFalse();
})->with([
    '/storage/uploads/../../logout',
    '/storage/uploads/%2e%2e/%2e%2e/logout',
    '/storage/uploads/%2E%2E/x.png',
    '/storage/uploads/.%2e/x.png',
    '/storage/uploads/%252e%252e/x.png',
    '/storage/uploads/a/..',
]);

it('still keeps a normal upload path', function () {
    expect(UploadedImageSrcSanitizer::isAllowed('/storage/uploads/abc123.png'))->toBeTrue();
});
