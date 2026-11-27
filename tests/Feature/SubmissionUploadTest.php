<?php

use App\Ai\AnswerReading\SheetPages;
use App\Models\Delegation;
use App\Models\MarkModeration;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\Simulation\SheetFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('submissions');
    Storage::fake('public');
    $this->mine = Delegation::factory()->create(['name' => 'Mine']);
    $this->theirs = Delegation::factory()->create(['name' => 'Theirs']);
    $this->section = Section::factory()->create(['title' => 'Algebra']);
    $this->own = Student::factory()->create(['delegation_id' => $this->mine->id, 'serialNo' => 'MIN001']);
    $this->foreign = Student::factory()->create(['delegation_id' => $this->theirs->id, 'serialNo' => 'THE001']);
    $this->examiner = User::factory()->create(['role_id' => 4, 'team' => 'Mine']);
    $this->host = User::factory()->create(['role_id' => 1]);

    $this->upload = fn (?User $user, Student $student, array $payload) => $this->actingAs($user)->post(route('submissions.store'), [
        'student_id' => $student->id, 'section_id' => $this->section->id,
    ] + $payload);
    $this->file = fn (string $name, string $bytes) => UploadedFile::fake()->createWithContent($name, $bytes);
});

test('an examiner uploads a pdf for an own student and it is stored privately under a random name', function () {
    ($this->upload)($this->examiner, $this->own, ['file' => ($this->file)('../../evil name.pdf', SheetFiles::pdf())])
        ->assertRedirect(route('submissions.index'))->assertSessionHas('success');

    $s = Submission::sole();
    expect($s->disk)->toBe('submissions')->and($s->uploaded_by)->toBe($this->examiner->id)->and($s->pages)->toBe(1)
        ->and($s->file)->toMatch('/^[A-Za-z0-9]{40}\.pdf$/');
    Storage::disk('submissions')->assertExists($s->file);
    expect(Storage::disk('public')->allFiles())->toBe([]);
    expect(config('filesystems.disks.submissions.root'))->not->toContain(public_path());
});

test('an examiner cannot upload for another delegation', function () {
    ($this->upload)($this->examiner, $this->foreign, ['file' => ($this->file)('a.pdf', SheetFiles::pdf())])->assertForbidden();
    expect(Submission::count())->toBe(0)->and(Storage::disk('submissions')->allFiles())->toBe([]);
});

test('a read-only account cannot upload, and a grade grant reaches only its own delegation', function () {
    $viewer = User::factory()->withoutRole()->create();
    $viewer->grantPermission('view', $this->mine);
    ($this->upload)($viewer, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf())])->assertForbidden();

    $grader = User::factory()->withoutRole()->create();
    $grader->grantPermission('grade', $this->mine);
    ($this->upload)($grader, $this->foreign, ['file' => ($this->file)('a.pdf', SheetFiles::pdf())])->assertForbidden();
    ($this->upload)($grader, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf())])->assertRedirect();
    expect(Submission::count())->toBe(1);
});

test('the host uploads for any delegation', function () {
    ($this->upload)($this->host, $this->foreign, ['file' => ($this->file)('a.pdf', SheetFiles::pdf())])->assertRedirect(route('submissions.index'));
    expect(Submission::sole()->uploaded_by)->toBe($this->host->id);
});

test('uploads are refused once the delegation and section are moderated, and by examiners once submitted', function () {
    $pdf = fn () => ['file' => ($this->file)('a.pdf', SheetFiles::pdf())];

    MarkModeration::move($this->mine->id, $this->section->id, ['open'], 'submitted', $this->host);
    ($this->upload)($this->examiner, $this->own, $pdf())->assertForbidden();
    ($this->upload)($this->host, $this->own, $pdf())->assertRedirect();

    MarkModeration::move($this->mine->id, $this->section->id, ['submitted'], 'moderated', $this->host);
    ($this->upload)($this->examiner, $this->own, $pdf())->assertForbidden();
    ($this->upload)($this->host, $this->own, $pdf())->assertForbidden();
    expect(Submission::count())->toBe(1);

    $otherSection = Section::factory()->create();
    $this->actingAs($this->examiner)->post(route('submissions.store'), ['student_id' => $this->own->id, 'section_id' => $otherSection->id] + $pdf())->assertRedirect();
});

test('files are judged by their bytes, not their name or content type', function (string $name, string $bytes) {
    ($this->upload)($this->examiner, $this->own, ['files' => [($this->file)($name, $bytes)]])->assertSessionHasErrors('file');
    expect(Submission::count())->toBe(0)->and(Storage::disk('submissions')->allFiles())->toBe([]);
})->with([
    'html named pdf' => ['answers.pdf', '<html><script>alert(1)</script></html>'],
    'html named jpg' => ['photo.jpg', '<html><script>alert(1)</script></html>'],
    'script named png' => ['photo.png', "#!/bin/sh\nrm -rf /\n"],
    'pdf header with html body' => ['answers.pdf', "%PDF-1.4\n<html><script>alert(1)</script></html>"],
    'png header, garbage body' => ['photo.png', "\x89PNG\r\n\x1a\n not really a png"],
    'jpeg header, garbage body' => ['photo.jpg', "\xFF\xD8\xFF\xE0 not really a jpeg"],
    'gif' => ['photo.png', "GIF89a\x01\x00\x01\x00"],
]);

test('a pdf with too many pages is refused', function () {
    config(['submissions.max_pages' => 2]);
    ($this->upload)($this->examiner, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf('x', 3))])->assertSessionHasErrors('file');
    ($this->upload)($this->examiner, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf('x', 2))])->assertRedirect(route('submissions.index'));
    expect(Submission::sole()->pages)->toBe(2);
});

test('a file over the size limit is refused', function () {
    config(['submissions.max_file_kb' => 1]);
    ($this->upload)($this->examiner, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf('x', 1).str_repeat(' ', 3000))])->assertSessionHasErrors('file');
    expect(Submission::count())->toBe(0);
});

test('photos over the total size are refused', function () {
    config(['submissions.max_file_kb' => 10, 'submissions.max_total_kb' => 1]);
    ($this->upload)($this->examiner, $this->own, ['files' => [($this->file)('1.jpg', SheetFiles::jpeg()), ($this->file)('2.jpg', SheetFiles::jpeg())]])->assertSessionHasErrors('files');
    expect(Submission::count())->toBe(0);
});

test('too many photos are refused', function () {
    config(['submissions.max_pages' => 2]);
    $photos = fn (int $n) => ['files' => array_map(fn ($i) => ($this->file)("$i.jpg", SheetFiles::jpeg()), range(1, $n))];
    ($this->upload)($this->examiner, $this->own, $photos(3))->assertSessionHasErrors('files');
    ($this->upload)($this->examiner, $this->own, $photos(2))->assertRedirect(route('submissions.index'));
});

test('a pdf cannot be mixed with photos', function () {
    ($this->upload)($this->examiner, $this->own, ['files' => [($this->file)('a.pdf', SheetFiles::pdf()), ($this->file)('b.jpg', SheetFiles::jpeg())]])->assertSessionHasErrors('file');
    expect(Submission::count())->toBe(0);
});

test('photos become one pdf in the order given, without exif or gps, and answer reading can render it', function () {
    $gps = SheetFiles::jpeg(gps: true);
    expect($gps)->toContain("Exif\0\0")->and(@exif_read_data('data://image/jpeg;base64,'.base64_encode($gps))['GPSLatitudeRef'] ?? null)->toBe('N');

    ($this->upload)($this->examiner, $this->own, ['files' => [
        ($this->file)('1.jpg', $gps), ($this->file)('2.png', SheetFiles::png()), ($this->file)('3.jpg', SheetFiles::jpeg(orientation: 6)),
    ]])->assertRedirect(route('submissions.index'));

    $s = Submission::sole();
    $stored = Storage::disk('submissions')->get($s->file);
    expect($s->pages)->toBe(3)->and(SheetPages::sniff($stored))->toBe('application/pdf')
        ->and($stored)->not->toContain('Exif')->and($stored)->not->toContain('GPS')
        ->and($stored)->toContain('/Rotate 90');

    $jpegs = [];
    preg_match_all('/stream\r?\n(\xFF\xD8.*?\xFF\xD9)\r?\nendstream/s', $stored, $jpegs);
    expect($jpegs[1])->toHaveCount(2);
    foreach ($jpegs[1] as $j) {
        $exif = @exif_read_data('data://image/jpeg;base64,'.base64_encode($j));
        expect($exif === false || ! isset($exif['GPSLatitude']) && ! isset($exif['Orientation']))->toBeTrue();
        expect(@getimagesizefromstring($j))->not->toBeFalse();
    }

    expect(app(SheetPages::class)->images($stored))->toHaveCount(3);
});

test('a replaced sheet is kept as an older version and the newest is the current one', function () {
    ($this->upload)($this->examiner, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf('first'))]);
    ($this->upload)($this->host, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf('second'))]);

    [$old, $new] = Submission::orderBy('id')->get()->all();
    expect($old->uploaded_by)->toBe($this->examiner->id)->and($new->uploaded_by)->toBe($this->host->id)
        ->and($old->isCurrent())->toBeFalse()->and($new->isCurrent())->toBeTrue()
        ->and($old->file)->not->toBe($new->file);
    Storage::disk('submissions')->assertExists($old->file);
    Storage::disk('submissions')->assertExists($new->file);

    $this->actingAs($this->host)->get(route('submissions.index'))->assertOk()->assertSee('(replaced)');
    $this->actingAs($this->examiner)->get(route('submissions.download', $old->id))->assertOk();
});

test('a download is an attachment, typed as pdf and not sniffable', function () {
    ($this->upload)($this->examiner, $this->own, ['file' => ($this->file)('a.pdf', SheetFiles::pdf())]);
    $s = Submission::sole();

    $r = $this->actingAs($this->examiner)->get(route('submissions.download', $s->id))->assertOk();
    expect($r->headers->get('Content-Disposition'))->toStartWith('attachment')->toContain('MIN001_Algebra.pdf')
        ->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($r->headers->get('Content-Type'))->toBe('application/pdf');

    $this->actingAs(User::factory()->create(['role_id' => 4, 'team' => 'Theirs']))->get(route('submissions.download', $s->id))->assertForbidden();
});

test('the upload form lists only the students the user may upload for', function () {
    $this->actingAs($this->examiner)->get(route('submissions.upload'))->assertOk()->assertSee('MIN001')->assertDontSee('THE001');
    $this->actingAs($this->host)->get(route('submissions.upload'))->assertOk()->assertSee('MIN001')->assertSee('THE001');
});
