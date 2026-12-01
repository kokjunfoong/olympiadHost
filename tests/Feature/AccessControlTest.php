<?php

use App\Http\Middleware\VerifyCsrfToken;
use App\Models\User;
use Illuminate\Support\Facades\File;

// Pages that must never be reachable without signing in.
dataset('protected_get_routes', [
    '/sections', '/questions/1/editor', '/questions/1/logs', '/voting', '/voting/1',
    '/comments/1', '/comment/1', '/moderation', '/moderation/1/1', '/students',
    '/submissions', '/submissions/1/download', '/downloads/translations',
    '/downloads/untranslated', '/translation', '/pdfs/example.pdf',
]);

dataset('protected_post_routes', [
    '/vote/1', '/unvote/1', '/voting', '/comments/1', '/moderation/1/1/save',
    '/students', '/upload-image', '/ckeditor/upload',
]);

test('guests are sent to login from protected pages', function (string $uri) {
    $this->get($uri)->assertRedirect('/login');
})->with('protected_get_routes');

test('guests cannot post to protected endpoints', function (string $uri) {
    $this->withoutMiddleware(VerifyCsrfToken::class)
        ->post($uri)->assertRedirect('/login');
})->with('protected_post_routes');

test('debug and broken routes are gone', function (string $uri) {
    $this->get($uri)->assertNotFound();
})->with(['/api-test', '/test-openai', '/api/students', '/info.php']);

test('the pdf route refuses path traversal', function (string $name) {
    $this->actingAs(User::factory()->create())->get('/pdfs/'.$name)->assertNotFound();
})->with(['..%2F.env', '../../.env', '%2E%2E/%2E%2E/composer.json', 'nope.pdf']);

test('the pdf route serves a question pdf but nothing outside the shared folders', function () {
    File::ensureDirectoryExists(public_path('pdfs/questions'));
    $path = public_path('pdfs/questions/access-test.pdf');
    file_put_contents($path, '%PDF-1.4 test');
    file_put_contents(public_path('pdfs/access-test.pdf'), '%PDF-1.4 test');
    try {
        $this->actingAs(User::factory()->create())->get('/pdfs/questions/access-test.pdf')->assertOk();
        $this->actingAs(User::factory()->create())->get('/pdfs/access-test.pdf')->assertNotFound();
    } finally {
        @unlink($path);
    }
});

test('a delegate gets 403 on admin or host pages', function (string $uri) {
    $this->actingAs(User::factory()->create(['role_id' => 4]))
        ->get($uri)->assertForbidden();
})->with(['/create', '/createPoll', '/students/create', '/users', '/delegations/view']);

test('an admin can reach admin pages but not host pages', function () {
    $admin = User::factory()->create(['role_id' => 2]);
    $this->actingAs($admin)->get('/users')->assertForbidden();
    $this->actingAs($admin)->get('/students/create')->assertOk();
});
