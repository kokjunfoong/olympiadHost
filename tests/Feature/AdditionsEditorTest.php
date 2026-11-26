<?php

use App\Models\Addition;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->admin = User::factory()->create(['role_id' => 2]);
    $this->pdfDir = public_path('pdfs/additions');
    $this->existing = File::isDirectory($this->pdfDir)
        ? collect(File::files($this->pdfDir))->map->getPathname()->all()
        : null;
});

afterEach(function () {
    if ($this->existing === null) {
        File::deleteDirectory($this->pdfDir);
        return;
    }
    foreach (File::files($this->pdfDir) as $file) {
        if (! in_array($file->getPathname(), $this->existing, true)) {
            File::delete($file->getPathname());
        }
    }
});

dataset('kinds', ['header', 'footer']);

test('the editor page renders for an admin', function (string $kind) {
    $this->actingAs($this->admin)->get(route("additions.{$kind}Editor"))->assertOk();
})->with('kinds');

test('saving content creates the row once and then updates it', function (string $kind) {
    $route = route("{$kind}.save-{$kind}");

    $this->actingAs($this->admin)->post($route, [$kind => '<p>one</p>'])->assertSessionHas('success');
    $this->actingAs($this->admin)->post($route, [$kind => '<p>two</p>'])->assertSessionHas('success');

    expect(Addition::where('type', $kind)->count())->toBe(1);
    expect(Addition::where('type', $kind)->first()->content)->toBe('<p>two</p>');
})->with('kinds');

test('saving requires content', function (string $kind) {
    $this->actingAs($this->admin)->post(route("{$kind}.save-{$kind}"), [])->assertSessionHasErrors($kind);
    expect(Addition::where('type', $kind)->first()->content)->toContain('Default');
})->with('kinds');

test('an image upload is stored on the public disk and recorded', function (string $kind) {
    Storage::fake('public');

    $this->actingAs($this->admin)
        ->post(route("{$kind}.upload-image"), ['image' => UploadedFile::fake()->image('logo.png')])
        ->assertSessionHas('success');

    $path = Addition::where('type', $kind)->first()->image_path;
    expect($path)->toStartWith("{$kind}s/");
    Storage::disk('public')->assertExists($path);
})->with('kinds');

test('a non-image upload is rejected', function (string $kind) {
    Storage::fake('public');

    $this->actingAs($this->admin)
        ->post(route("{$kind}.upload-image"), ['image' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
        ->assertSessionHasErrors('image');

    expect(Addition::where('type', $kind)->first()->image_path)->toBeNull();
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
})->with('kinds');

test('generating the pdf writes a pdf and records its path', function (string $kind) {
    Addition::where('type', $kind)->update(['content' => '<p>Hello</p>']);

    $this->actingAs($this->admin)->get(route("{$kind}.generate-pdf"))->assertSessionHas('success');

    $addition = Addition::where('type', $kind)->first();
    expect($addition->pdf_path)->toBe("pdfs/additions/{$kind}.pdf");
    expect(file_get_contents(public_path($addition->pdf_path)))->toStartWith('%PDF');
})->with('kinds');

test('generating the pdf without a row redirects with an error', function (string $kind) {
    Addition::where('type', $kind)->delete();
    $this->actingAs($this->admin)->get(route("{$kind}.generate-pdf"))->assertSessionHas('error');
})->with('kinds');

test('an examiner is blocked from the addition routes', function (string $kind) {
    $examiner = User::factory()->create(['role_id' => 4]);

    $this->actingAs($examiner)->get(route("additions.{$kind}Editor"))->assertRedirect(route('unauthorized'));
    $this->actingAs($examiner)->post(route("{$kind}.save-{$kind}"), [$kind => 'x'])->assertRedirect(route('unauthorized'));
    $this->actingAs($examiner)->get(route("{$kind}.generate-pdf"))->assertRedirect(route('unauthorized'));
    expect(Addition::where('type', $kind)->first()->content)->toContain('Default');
})->with('kinds');
