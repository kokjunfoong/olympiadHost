<?php

use App\Ai\ModelCatalog;
use App\Models\Poll;
use App\Models\QuestionTranslation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Auth\Events\OtherDeviceLogout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(fn () => Permissions::install());

/** The password hash an earlier request stored in this user's session (AuthenticateSession). */
function sessionPasswordHash(User $user): string
{
    test()->actingAs($user)->get('/dashboard')->assertOk();

    return (string) session('password_hash_web');
}

it('logs another session out after a profile password change, and ends other devices', function () {
    Event::fake([OtherDeviceLogout::class]);
    $user = User::factory()->create();
    $oldSession = sessionPasswordHash($user);
    expect($oldSession)->not->toBe('');

    Volt::actingAs($user)->test('profile.update-password-form')
        ->set('current_password', 'password')->set('password', 'new-password-123')->set('password_confirmation', 'new-password-123')
        ->call('updatePassword')->assertHasNoErrors();
    Event::assertDispatched(OtherDeviceLogout::class);

    $this->flushSession();
    $this->actingAs($user->fresh())->withSession(['password_hash_web' => $oldSession])->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('logs another session out after a password reset', function () {
    Notification::fake();
    $user = User::factory()->create();
    $oldSession = sessionPasswordHash($user);
    $this->flushSession();
    auth()->logout();

    Volt::test('pages.auth.forgot-password')->set('email', $user->email)->call('sendPasswordResetLink');
    Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
        Volt::test('pages.auth.reset-password', ['token' => $notification->token])
            ->set('email', $user->email)->set('password', 'new-password-123')->set('password_confirmation', 'new-password-123')
            ->call('resetPassword')->assertHasNoErrors();

        return true;
    });

    $this->actingAs($user->fresh())->withSession(['password_hash_web' => $oldSession])->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('takes a fresh hash when the session changed user in-process, but still ends a stale one of the same user', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    sessionPasswordHash($a);
    $this->actingAs($b)->get('/dashboard')->assertOk();
    $this->assertAuthenticatedAs($b);

    $stale = sessionPasswordHash($b);
    $b->forceFill(['password' => Hash::make('changed-elsewhere')])->save();
    $this->flushSession();
    $this->actingAs($b->fresh())->withSession(['password_hash_web' => $stale, 'password_hash_user_web' => $b->id])->get('/dashboard')->assertRedirect(route('login'));
    $this->assertGuest();
});

it('keeps a session whose password did not change', function () {
    $user = User::factory()->create();
    $hash = sessionPasswordHash($user);

    $this->flushSession();
    $this->actingAs($user)->withSession(['password_hash_web' => $hash])->get('/dashboard')->assertOk();
    $this->assertAuthenticatedAs($user);
});

it('needs the current password to change the email, and only then', function () {
    $user = User::factory()->create(['email' => 'old@example.test']);
    $form = fn () => Volt::actingAs($user)->test('profile.update-profile-information-form');

    $form()->set('name', 'New Name')->call('updateProfileInformation')->assertHasNoErrors();
    expect($user->fresh()->name)->toBe('New Name');

    $form()->set('email', 'new@example.test')->call('updateProfileInformation')
        ->assertHasErrors(['current_password' => 'required'])->assertSee('Enter your current password to change your email.');
    $form()->set('email', 'new@example.test')->set('current_password', 'wrong')->call('updateProfileInformation')
        ->assertHasErrors(['current_password'])->assertSee('The current password is incorrect.')->assertSet('current_password', '');
    expect($user->fresh()->email)->toBe('old@example.test');

    $form()->set('email', 'new@example.test')->set('current_password', 'password')->call('updateProfileInformation')->assertHasNoErrors();
    expect($user->fresh()->email)->toBe('new@example.test');
});

it('refuses deleting yourself and the last site-wide host', function () {
    $host = User::factory()->create();
    $host->grantRole('host');
    $admin = User::factory()->create();
    $admin->grantPermission('manage-users');

    $this->actingAs($host)->delete(route('users.destroy', $host))->assertRedirect(route('users.index'))->assertSessionHas('error', 'You cannot delete your own account.');
    $this->actingAs($admin)->delete(route('users.destroy', $host))->assertSessionHas('error', 'At least one user must keep the site-wide host role.');
    expect(User::find($host->id))->not->toBeNull();

    $second = User::factory()->create();
    $second->grantRole('host');
    $this->actingAs($admin)->delete(route('users.destroy', $host))->assertSessionHas('success');
    expect(User::find($host->id))->toBeNull();
});

it('answers 404 for a translation PDF whose file is missing or whose path the disk refuses', function (?string $path) {
    $host = User::factory()->create();
    $host->grantRole('host');
    $qt = QuestionTranslation::factory()->create(['file_path' => $path]);

    $this->actingAs($host)->get("/translationPDF/{$qt->id}/file")->assertNotFound();
})->with([null, 'translations/missing.pdf', '../outside.pdf', 'a/../../b.pdf']);

it('refuses model ids with .. or a leading slash and keeps real ids', function (string $id, bool $ok) {
    expect(preg_match(ModelCatalog::ID_REGEX, $id) === 1)->toBe($ok);
})->with([
    ['openai/gpt-oss-120b', true],
    ['google/gemma-4-31b-it:free', true],
    ['qwen/qwen3.8-27b', true],
    ['gemini-3.5-flash', true],
    ['llama3.1:8b', true],
    ['meta-llama/Llama-3.3-70B-Instruct-Turbo', true],
    ['../etc/passwd', false],
    ['a/../b', false],
    ['models/..', false],
    ['/v1/models', false],
]);

it('answers 403 on a global-permission route whether or not the id exists', function () {
    $user = User::factory()->create();
    $poll = Poll::factory()->create();

    $this->actingAs($user)->get('/voting/'.$poll->id.'/manage')->assertForbidden();
    $this->actingAs($user)->get('/voting/999999/manage')->assertForbidden();
});
