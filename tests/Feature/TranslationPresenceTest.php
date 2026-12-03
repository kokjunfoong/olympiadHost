<?php

use App\Models\Delegation;
use App\Models\QuestionTranslation;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Broadcasting\BroadcastManager;

function useTranslationReverb(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'k',
        'broadcasting.connections.reverb.secret' => 's',
        'broadcasting.connections.reverb.app_id' => '1',
        'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
        'olym.live.enabled' => true,
        'olym.live.key' => 'k',
    ]);
    app(BroadcastManager::class)->forgetDrivers();
    require base_path('routes/channels.php');
}

beforeEach(function () {
    $this->delegation = Delegation::factory()->create(['name' => 'Narnia']);
    Delegation::factory()->create(['name' => 'Atlantis']);
    $this->translation = Translation::factory()->create(['delegation_id' => $this->delegation->id, 'language' => 'French']);
    $this->qt = QuestionTranslation::factory()->create([
        'translation_id' => $this->translation->id,
        'content' => '<p>same-body</p>',
        'title' => 'Kept title',
    ]);
    $this->leader = User::factory()->create([
        'role_id' => 3,
        'team' => 'Narnia',
        'name' => 'Nia Editor',
        'email' => 'nia.editor@demo.test',
    ]);
    $this->rival = User::factory()->create([
        'role_id' => 3,
        'team' => 'Atlantis',
        'name' => 'Rival Editor',
        'email' => 'rival.editor@demo.test',
    ]);
});

test('the translation presence channel gives id and name only to someone who can view it', function () {
    useTranslationReverb();
    $auth = ['channel_name' => 'presence-translation.'.$this->translation->id, 'socket_id' => '123.456'];

    $response = $this->actingAs($this->leader)->post('/broadcasting/auth', $auth)->assertOk();
    $data = json_decode((string) $response->json('channel_data'), true);

    expect($data['user_info'])->toBe(['id' => $this->leader->id, 'name' => 'Nia Editor'])
        ->and(array_keys($data['user_info']))->toBe(['id', 'name'])
        ->and($response->getContent())->not->toContain('nia.editor@demo.test');

    $this->actingAs($this->rival)->post('/broadcasting/auth', $auth)->assertForbidden();
});

test('a guest cannot subscribe to a translation presence channel', function () {
    useTranslationReverb();

    $this->post('/broadcasting/auth', [
        'channel_name' => 'presence-translation.'.$this->translation->id,
        'socket_id' => '1.2',
    ])->assertRedirect();
});

test('a read-only member who can view the translation cannot save it', function () {
    useTranslationReverb();
    $reader = User::factory()->withoutRole()->create(['name' => 'Read Only', 'email' => 'reader@demo.test']);
    $reader->grantRole('read-only', $this->delegation);

    $this->actingAs($reader)->post('/broadcasting/auth', [
        'channel_name' => 'presence-translation.'.$this->translation->id,
        'socket_id' => '123.456',
    ])->assertOk();

    $this->actingAs($reader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>nope</p>',
        'base_updated_at' => $this->qt->versionToken(),
    ])->assertForbidden();

    expect($this->qt->fresh()->content)->toBe('<p>same-body</p>');
});

test('another delegation cannot save a translation', function () {
    $this->actingAs($this->rival)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>hacked</p>',
        'base_updated_at' => $this->qt->versionToken(),
    ])->assertForbidden();

    expect($this->qt->fresh()->content)->toBe('<p>same-body</p>');
});

test('a save with the current version token updates the translation', function () {
    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>fresh</p>',
        'title' => 'Fresh title',
        'base_updated_at' => $this->qt->fresh()->versionToken(),
    ])->assertRedirect(route('question-translation.editor', $this->qt->id))
        ->assertSessionHas('success');

    expect($this->qt->fresh()->content)->toBe('<p>fresh</p>')
        ->and($this->qt->fresh()->title)->toBe('Fresh title');
});

test('a save without a version token is refused even with confirm overwrite', function () {
    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>skipped</p>',
        'confirm_overwrite' => '1',
    ])->assertRedirect(route('question-translation.editor', $this->qt->id))
        ->assertSessionHas('error', __('translation.version_token_required'));

    expect($this->qt->fresh()->content)->toBe('<p>same-body</p>');
});

test('a newer row refuses the save and shows that version, and confirm overwrite then saves', function () {
    $stale = $this->qt->fresh()->versionToken();
    $this->travel(2)->seconds();
    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>same-body</p>',
        'title' => 'Kept title',
        'base_updated_at' => $stale,
    ])->assertRedirect()->assertSessionHas('success');

    expect($this->qt->fresh()->versionToken())->not->toBe($stale)
        ->and($this->qt->fresh()->content)->toBe('<p>same-body</p>')
        ->and($this->qt->fresh()->title)->toBe('Kept title');

    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>replacement</p>',
        'title' => 'Mine title',
        'base_updated_at' => $stale,
    ])->assertRedirect(route('question-translation.editor', $this->qt->id))
        ->assertSessionHas('error', __('translation.overwrite_conflict'));

    expect($this->qt->fresh()->content)->toBe('<p>same-body</p>')
        ->and($this->qt->fresh()->title)->toBe('Kept title');

    $this->actingAs($this->leader)->get(route('question-translation.editor', $this->qt->id))
        ->assertOk()
        ->assertSee(__('translation.overwrite_conflict'))
        ->assertSee('Kept title')
        ->assertSee('same-body')
        ->assertSee('name="confirm_overwrite"', false)
        ->assertSee('value="'.$stale.'"', false);

    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>replacement</p>',
        'title' => 'Mine title',
        'base_updated_at' => $stale,
        'confirm_overwrite' => '1',
    ])->assertRedirect(route('question-translation.editor', $this->qt->id))
        ->assertSessionHas('success');

    expect($this->qt->fresh()->content)->toBe('<p>replacement</p>')
        ->and($this->qt->fresh()->title)->toBe('Mine title')
        ->and($this->qt->fresh()->versionToken())->not->toBe($stale);
});

test('a second save in the same second with the earlier token conflicts', function () {
    $this->freezeTime();
    $stale = $this->qt->fresh()->versionToken();

    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>first</p>',
        'base_updated_at' => $stale,
    ])->assertRedirect()->assertSessionHas('success');

    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>second</p>',
        'base_updated_at' => $stale,
    ])->assertRedirect(route('question-translation.editor', $this->qt->id))
        ->assertSessionHas('error', __('translation.overwrite_conflict'));

    expect($this->qt->fresh()->content)->toBe('<p>first</p>')
        ->and($this->qt->fresh()->versionToken())->not->toBe($stale);

    $this->actingAs($this->leader)->put(route('translations.update', $this->qt->id), [
        'content' => '<p>future</p>',
        'base_updated_at' => '9999999999',
    ])->assertSessionHas('error', __('translation.overwrite_conflict'));

    expect($this->qt->fresh()->content)->toBe('<p>first</p>');
});

test('the editor page carries the presence line and the version token', function () {
    $html = $this->actingAs($this->leader)->get(route('question-translation.editor', $this->qt->id))->assertOk()->getContent();

    expect($html)->toContain('id="translation-presence" hidden')
        ->and($html)->toContain('data-channel="translation.'.$this->translation->id.'"')
        ->and($html)->toContain('name="base_updated_at" value="'.$this->qt->fresh()->versionToken().'"')
        ->and($html)->toContain(__('translation.also_here'))
        ->and($html)->toContain('window.olymLiveConnected')
        ->and($html)->toContain('Echo.join');
});
