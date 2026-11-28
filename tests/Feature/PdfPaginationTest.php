<?php

use App\Models\Addition;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    config(['dompdf.options.chroot' => [realpath(base_path()), realpath(public_path())]]);
    $this->imageDir = public_path('storage/uploads');
    $this->imageName = 'pagination-'.uniqid().'.png';
    File::ensureDirectoryExists($this->imageDir);
    $img = imagecreatetruecolor(300, 450);
    imagefill($img, 0, 0, imagecolorallocate($img, 200, 30, 30));
    imagepng($img, $this->imageDir.'/'.$this->imageName);

    Addition::updateOrCreate(['type' => 'header'], ['content' => '<p>HDRTXT</p>']);
    Addition::updateOrCreate(['type' => 'footer'], ['content' => '<p>FTRTXT</p>']);

    $this->section = Section::factory()->create(['title' => 'SECTIONTITLE']);
    $this->translation = Translation::factory()->create();
    $this->user = User::factory()->create(['role_id' => 4, 'team' => $this->translation->delegation->name]);

    $this->contents = [];
    foreach (range(1, 8) as $n) {
        $body = '<p>Q'.$n.'FIRST</p>';
        if ($n === 4) {
            $body .= '<img src="/storage/uploads/'.$this->imageName.'">';
        }
        foreach (range(1, $n * 2) as $i) {
            $body .= '<p>Q'.$n.'LINE'.$i.'</p>';
        }
        if ($n === 6) {
            foreach (range(1, 120) as $i) {
                $body .= '<p>Q6BIG'.$i.'</p>';
            }
        }
        $body .= '<p>Q'.$n.'LAST</p>';
        $this->contents[$n] = $body;
        $q = Question::create(['section_id' => $this->section->id, 'title' => 'Q'.$n.'TITLE', 'content' => $body]);
        QuestionTranslation::create(['question_id' => $q->id, 'translation_id' => $this->translation->id, 'content' => $body]);
    }
});

afterEach(function () {
    File::delete($this->imageDir.'/'.$this->imageName);
});

function pdfPages(string $pdf): array
{
    $file = tempnam(sys_get_temp_dir(), 'pdfpg');
    file_put_contents($file, $pdf);
    preg_match('/Pages:\s+(\d+)/', shell_exec('pdfinfo '.escapeshellarg($file)), $m);
    $pages = [];
    foreach (range(1, (int) $m[1]) as $p) {
        $pages[$p] = shell_exec('pdftotext -layout -f '.$p.' -l '.$p.' '.escapeshellarg($file).' -');
    }
    unlink($file);

    return $pages;
}

function assertPaginated(array $pages): void
{
    expect(count($pages))->toBeGreaterThan(2);

    foreach ($pages as $n => $text) {
        $body = trim(str_replace(['HDRTXT', 'FTRTXT', 'SECTIONTITLE', 'Section:'], '', $text));
        expect($body)->not->toBe('', "page $n has only header, footer or section title");
    }

    $pageOf = function (string $needle) use ($pages) {
        foreach ($pages as $n => $text) {
            if (str_contains($text, $needle)) {
                return $n;
            }
        }

        return null;
    };

    foreach ([1, 2, 3, 4, 5, 7, 8] as $q) {
        $title = $pageOf('Q'.$q.'TITLE');
        $last = $pageOf('Q'.$q.'LAST');
        expect($title)->not->toBeNull()->and($last)->toBe($title, "question $q split across pages");
    }

    expect($pageOf('Q6BIG120'))->toBeGreaterThan($pageOf('Q6TITLE'));
    expect(substr_count(implode('', $pages), 'SECTIONTITLE'))->toBe(1);
}

test('untranslated section pdf never splits a fitting question and leaves no blank page', function () {
    $response = $this->actingAs($this->user)->get(route('downloads.downloadUntranslatedPdf', $this->section->id));
    $response->assertOk();
    expect($response->getContent())->toContain('/Image');
    assertPaginated(pdfPages($response->getContent()));
});

test('translated section pdf never splits a fitting question and leaves no blank page', function () {
    $response = $this->actingAs($this->user)->get(route('downloads.downloadTranslatedPdf', [$this->translation->id, $this->section->id]));
    $response->assertOk();
    expect($response->getContent())->toContain('/Image');
    assertPaginated(pdfPages($response->getContent()));
});
