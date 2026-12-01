<?php

use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\Simulation\SheetFiles;
use App\Support\Uploads\ClamdClient;
use App\Support\Uploads\MalwareScanner;
use App\Support\Uploads\ScannerUnavailable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('submissions');
    $this->mine = Delegation::factory()->create(['name' => 'Mine']);
    $this->theirs = Delegation::factory()->create(['name' => 'Theirs']);
    $this->section = Section::factory()->create(['title' => 'Algebra']);
    $this->own = Student::factory()->create(['delegation_id' => $this->mine->id, 'serialNo' => 'MIN001']);
    $this->foreign = Student::factory()->create(['delegation_id' => $this->theirs->id, 'serialNo' => 'THE001']);
    $this->examiner = User::factory()->create(['role_id' => 4, 'team' => 'Mine']);
    $this->other = User::factory()->create(['role_id' => 4, 'team' => 'Theirs']);
    $this->upload = fn () => $this->actingAs($this->examiner)->post(route('submissions.store'), [
        'student_id' => $this->own->id, 'section_id' => $this->section->id,
        'file' => UploadedFile::fake()->createWithContent('a.pdf', SheetFiles::pdf()),
    ]);
    $this->fakeScanner = function (?string $signature, bool $down = false) {
        app()->instance(MalwareScanner::class, new class($signature, $down) extends MalwareScanner
        {
            public function __construct(private ?string $signature, private bool $down) {}

            protected function verdict(string $driver, string $bytes): ?string
            {
                return $this->down ? throw new ScannerUnavailable('down') : $this->signature;
            }
        });
    };
});

test('driver none scans nothing and stores the sheet', function () {
    config(['submissions.scan.driver' => 'none']);
    ($this->fakeScanner)('Eicar-Test', down: true);
    ($this->upload)()->assertRedirect(route('submissions.index'));
    expect(Submission::count())->toBe(1);
});

test('a clean scan stores the sheet', function () {
    config(['submissions.scan.driver' => 'clamav']);
    ($this->fakeScanner)(null);
    ($this->upload)()->assertRedirect(route('submissions.index'));
    expect(Submission::count())->toBe(1);
});

test('an infected file is refused with a safe message and audited', function () {
    config(['submissions.scan.driver' => 'clamav']);
    ($this->fakeScanner)('Eicar-Test-Signature');
    ($this->upload)()->assertSessionHasErrors('file');
    expect(session('errors')->first('file'))->toBe(__('submissions.malware_found'))->not->toContain('Eicar');
    expect(Submission::count())->toBe(0)->and(Storage::disk('submissions')->allFiles())->toBe([]);
    $event = AuditEvent::where('action', 'submission.infected')->sole();
    expect($event->delegation_id)->toBe($this->mine->id)->and($event->actor_id)->toBe($this->examiner->id);
});

test('an unreachable scanner refuses the upload when fail closed', function () {
    config(['submissions.scan.driver' => 'clamav', 'submissions.scan.fail_closed' => true]);
    ($this->fakeScanner)(null, down: true);
    ($this->upload)()->assertSessionHasErrors('file');
    expect(session('errors')->first('file'))->toBe(__('submissions.scan_unavailable'));
    expect(Submission::count())->toBe(0);
});

test('an unreachable scanner stores the upload and warns when fail open', function () {
    config(['submissions.scan.driver' => 'clamav', 'submissions.scan.fail_closed' => false]);
    ($this->fakeScanner)(null, down: true);
    Log::spy();
    ($this->upload)()->assertRedirect(route('submissions.index'));
    expect(Submission::count())->toBe(1);
    Log::shouldHaveReceived('warning')->once();
});

test('the real scanner against a dead socket is unavailable and fails closed', function () {
    config(['submissions.scan.driver' => 'clamav', 'submissions.scan.clamav_socket' => 'unix:///nonexistent/clamd.ctl']);
    ($this->upload)()->assertSessionHasErrors('file');
    expect(Submission::count())->toBe(0);
});

test('the clamd client frames INSTREAM and reads the verdict from a unix socket server', function () {
    $path = sys_get_temp_dir().'/olym-clamd-'.bin2hex(random_bytes(4)).'.sock';
    $server = stream_socket_server("unix://$path", $errno, $err);
    $payload = str_repeat('x', 70000);
    $client = new ClamdClient("unix://$path", 2);

    $run = function (string $reply) use ($server, $path, $client, $payload) {
        $peer = stream_socket_client("unix://$path");
        $conn = stream_socket_accept($server, 2);
        fwrite($conn, $reply);
        try {
            $verdict = $client->scanOver($peer, $payload);
            stream_set_blocking($conn, false);

            return [$verdict, stream_get_contents($conn)];
        } finally {
            fclose($peer);
            fclose($conn);
        }
    };

    [$verdict, $got] = $run("stream: OK\0");
    expect($verdict)->toBeNull();
    expect(substr($got, 0, 10))->toBe("zINSTREAM\0");
    expect(unpack('N', substr($got, 10, 4))[1])->toBe(65536)
        ->and(unpack('N', substr($got, 10 + 4 + 65536, 4))[1])->toBe(70000 - 65536)
        ->and(substr($got, -4))->toBe("\0\0\0\0")
        ->and(strlen($got))->toBe(10 + 4 + 65536 + 4 + (70000 - 65536) + 4);

    [$verdict] = $run("stream: Win.Test.EICAR_HDB-1 FOUND\0");
    expect($verdict)->toBe('Win.Test.EICAR_HDB-1');

    expect(fn () => $run("INSTREAM size limit exceeded. ERROR\0"))->toThrow(ScannerUnavailable::class);

    fclose($server);
    @unlink($path);
});

test('the clamd client refuses a bad address and a missing socket', function () {
    expect(fn () => (new ClamdClient('/var/run/clamd.ctl'))->scan('x'))->toThrow(ScannerUnavailable::class);
    expect(fn () => (new ClamdClient('unix:///nonexistent/clamd.ctl'))->scan('x'))->toThrow(ScannerUnavailable::class);
});

function twoVersions($t): array
{
    $old = Submission::create(['file' => 'old.pdf', 'disk' => 'submissions', 'pages' => 1, 'section_id' => $t->section->id, 'student_id' => $t->own->id, 'uploaded_by' => $t->examiner->id]);
    $new = Submission::create(['file' => 'new.pdf', 'disk' => 'submissions', 'pages' => 2, 'section_id' => $t->section->id, 'student_id' => $t->own->id, 'uploaded_by' => $t->examiner->id]);
    Storage::disk('submissions')->put('old.pdf', SheetFiles::pdf('old'));
    Storage::disk('submissions')->put('new.pdf', SheetFiles::pdf('new'));

    return [$old, $new];
}

test('the versions list shows every version with the newest as current and a download link each', function () {
    [$old, $new] = twoVersions($this);
    $r = $this->actingAs($this->examiner)->get(route('submissions.versions', $old->id))->assertOk();
    $r->assertSee(route('submissions.download', $old->id), false)->assertSee(route('submissions.download', $new->id), false);
    expect(substr_count($r->getContent(), __('submissions.current')))->toBe(1);
    $r->assertSeeInOrder([route('submissions.download', $new->id), route('submissions.download', $old->id)], false);
});

test('the versions list is denied to another delegation, a user without view, and tampered ids', function () {
    [$old] = twoVersions($this);
    $this->actingAs($this->other)->get(route('submissions.versions', $old->id))->assertForbidden();
    $nobody = User::factory()->withoutRole()->create();
    $this->actingAs($nobody)->get(route('submissions.versions', $old->id))->assertForbidden();
    $this->actingAs($this->examiner)->get(route('submissions.versions', 999999))->assertNotFound();
    $this->get('/submissions/abc/versions')->assertNotFound();
});

test('a guest is sent to login for the versions list', function () {
    [$old] = twoVersions($this);
    $this->get(route('submissions.versions', $old->id))->assertRedirect(route('login'));
});

test('a read-only grant on the own delegation may list and download versions', function () {
    [$old] = twoVersions($this);
    $viewer = User::factory()->withoutRole()->create();
    $viewer->grantPermission('view', $this->mine);
    $this->actingAs($viewer)->get(route('submissions.versions', $old->id))->assertOk();
    $this->actingAs($viewer)->get(route('submissions.download', $old->id))->assertOk();
});

test('an old version downloads for its owner with a version name and is denied by id tampering', function () {
    [$old, $new] = twoVersions($this);
    $r = $this->actingAs($this->examiner)->get(route('submissions.download', $old->id))->assertOk();
    expect($r->headers->get('Content-Disposition'))->toContain('MIN001_Algebra_v1.pdf');
    expect($this->actingAs($this->examiner)->get(route('submissions.download', $new->id))->headers->get('Content-Disposition'))->toContain('MIN001_Algebra.pdf')->not->toContain('_v');
    $this->actingAs($this->other)->get(route('submissions.download', $old->id))->assertForbidden();
});
