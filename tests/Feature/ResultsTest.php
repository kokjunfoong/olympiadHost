<?php

use App\Models\AuditEvent;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\MarkModeration;
use App\Models\Question;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use App\Support\Results\MedalRules;
use App\Support\Results\ResultsBoard;
use App\Support\Results\ResultsExport;
use App\Support\Results\ResultsPublication;
use Database\Factories\QuestionFactory;
use OpenSpout\Reader\XLSX\Reader;

function resultsHost(): User
{
    return User::factory()->create(['role_id' => 1]);
}

function resultsMember(Delegation $d, string $bundle = 'examiner'): User
{
    $u = User::factory()->withoutRole()->create();
    $u->grantRole($bundle, $d);

    return $u;
}

/** Two sections: A (two questions, max 5 each) and B (one question, no maximum); two delegations. */
function resultsWorld(): object
{
    $w = new stdClass;
    $w->a = Section::factory()->create(['title' => 'Section A']);
    $w->b = Section::factory()->create(['title' => 'Section B']);
    $w->a1 = QuestionFactory::new()->create(['section_id' => $w->a->id, 'max_marks' => 5]);
    $w->a2 = QuestionFactory::new()->create(['section_id' => $w->a->id, 'max_marks' => 5]);
    $w->b1 = QuestionFactory::new()->create(['section_id' => $w->b->id, 'max_marks' => null]);
    $w->d1 = Delegation::factory()->create(['name' => 'Alpha Land']);
    $w->d2 = Delegation::factory()->create(['name' => 'Beta Land']);
    $w->add = function (Delegation $d, string $name, array $marks) use ($w) {
        $s = Student::factory()->create(['delegation_id' => $d->id, 'name' => $name]);
        foreach ($marks as $q => $m) {
            Mark::create(['student_id' => $s->id, 'question_id' => $w->$q->id, 'marks' => $m]);
        }

        return $s;
    };
    $w->moderate = function (Delegation $d, Section $s) {
        MarkModeration::create(['delegation_id' => $d->id, 'section_id' => $s->id, 'state' => 'moderated']);
    };

    return $w;
}

function resultsRows(User $user, array $options = []): array
{
    return collect(ResultsBoard::build($user, $options)['rows'])->keyBy('name')->all();
}

test('ties share a rank, the next rank is skipped, and a student without marks is unranked', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'First', ['a1' => 5, 'a2' => 5, 'b1' => 2]);
    ($w->add)($w->d1, 'Tie one', ['a1' => 4, 'a2' => 4]);
    ($w->add)($w->d2, 'Tie two', ['a1' => 3.5, 'a2' => 4.5]);
    ($w->add)($w->d2, 'Last', ['a1' => 1]);
    ($w->add)($w->d2, 'Absent', []);

    $rows = resultsRows(resultsHost());

    expect($rows['First']['rank'])->toBe(1)
        ->and($rows['First']['total'])->toBe(12.0)
        ->and($rows['Tie one']['rank'])->toBe(2)
        ->and($rows['Tie two']['rank'])->toBe(2)
        ->and($rows['Last']['rank'])->toBe(4)
        ->and($rows['Absent']['rank'])->toBeNull()
        ->and($rows['Absent']['total'])->toBeNull();
});

test('percent counts only questions with a known maximum, and is empty when none is known', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Full', ['a1' => 5, 'a2' => 2.5, 'b1' => 9]);
    ($w->add)($w->d1, 'OnlyB', ['b1' => 4]);

    $rows = resultsRows(resultsHost());

    expect($rows['Full']['total'])->toBe(16.5)
        ->and($rows['Full']['percent'])->toBe(75.0)
        ->and($rows['Full']['sections'][$w->b->id]['percent'])->toBeNull()
        ->and($rows['OnlyB']['total'])->toBe(4.0)
        ->and($rows['OnlyB']['percent'])->toBeNull();
});

test('a section filter ranks by that section alone and an unknown section is a 404', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Strong A', ['a1' => 5, 'a2' => 5]);
    ($w->add)($w->d1, 'Strong B', ['a1' => 1, 'b1' => 50]);
    $host = resultsHost();

    $rows = resultsRows($host, ['section' => $w->a->id]);
    expect($rows['Strong A']['rank'])->toBe(1)->and($rows['Strong B']['total'])->toBe(1.0)->and($rows['Strong B']['rank'])->toBe(2);

    $this->actingAs($host)->get(route('results.index', ['section' => 99999]))->assertNotFound();
});

test('before publishing a delegation sees only its own students and moderated sections', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Mine', ['a1' => 3, 'a2' => 3, 'b1' => 7]);
    ($w->add)($w->d1, 'Mine too', ['a1' => 1, 'b1' => 1]);
    ($w->add)($w->d2, 'Stranger', ['a1' => 5, 'a2' => 5, 'b1' => 9]);
    ($w->moderate)($w->d1, $w->a);
    ($w->moderate)($w->d2, $w->a);
    $user = resultsMember($w->d1);

    $html = $this->actingAs($user)->get(route('results.index'))->assertOk()->getContent();

    expect($html)->toContain('Mine')->not->toContain('Stranger')->not->toContain('Beta Land')
        ->and($html)->toContain('provisional');
    $rows = resultsRows($user);
    expect($rows)->toHaveCount(2)
        ->and($rows['Mine']['total'])->toBe(6.0)
        ->and($rows['Mine']['rank'])->toBe(1)
        ->and($rows['Mine too']['rank'])->toBe(2)
        ->and($rows['Mine']['sections'][$w->b->id]['shown'])->toBeFalse()
        ->and($rows['Mine']['sections'][$w->b->id]['marks'])->toBeNull()
        ->and($rows['Mine']['provisional'])->toBeTrue();
});

test('the host sees every delegation and unmoderated marks before publishing', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Mine', ['a1' => 3, 'b1' => 7]);
    ($w->add)($w->d2, 'Stranger', ['a1' => 5, 'b1' => 9]);

    $rows = resultsRows(resultsHost());

    expect($rows)->toHaveCount(2)->and($rows['Stranger']['total'])->toBe(14.0)->and($rows['Stranger']['rank'])->toBe(1);
});

test('other delegations never leak through filters, sort, export or section filter before publishing', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Mine', ['a1' => 3]);
    ($w->add)($w->d2, 'Stranger Danger', ['a1' => 5]);
    ($w->moderate)($w->d1, $w->a);
    ($w->moderate)($w->d2, $w->a);
    $user = resultsMember($w->d1);

    $this->actingAs($user)->get(route('results.index', ['delegation' => $w->d2->id]))->assertForbidden();
    $this->actingAs($user)->get(route('results.csv', ['delegation' => $w->d2->id]))->assertForbidden();
    $this->actingAs($user)->get(route('results.xlsx', ['delegation' => $w->d2->id]))->assertForbidden();
    $this->actingAs($user)->get(route('results.pdf', ['delegation' => $w->d2->id]))->assertForbidden();
    $this->actingAs($user)->get(route('results.index', ['delegation' => 999999]))->assertForbidden();

    foreach (['rank', 'name', 'delegation', 'total', 'percent'] as $sort) {
        foreach (['asc', 'desc'] as $dir) {
            $q = ['sort' => $sort, 'dir' => $dir, 'section' => $w->a->id];
            $this->actingAs($user)->get(route('results.index', $q))->assertOk()->assertDontSee('Stranger Danger')->assertDontSee('Beta Land');
            $this->actingAs($user)->get(route('results.csv', $q))->assertOk()->assertDontSee('Stranger Danger', false)->assertDontSee('Beta Land', false);
        }
    }

    $this->actingAs($user)->get(route('results.index', ['sort' => 'password; drop table']))->assertSessionHasErrors('sort');
    $this->actingAs($user)->get(route('results.index', ['delegation' => 'x']))->assertSessionHasErrors('delegation');
    $csv = $this->actingAs($user)->get(route('results.csv'))->getContent();
    expect($csv)->toContain('Mine')->not->toContain('Stranger')->not->toContain('Beta');
    $cells = array_merge(...xlsxRows($this->actingAs($user)->get(route('results.xlsx'))->assertOk()->getContent()));
    expect($cells)->toContain('Mine')->not->toContain('Stranger Danger')->not->toContain('Beta Land');
});

test('a read-only global observer sees nothing before publishing and everything after', function () {
    $w = resultsWorld();
    ($w->add)($w->d2, 'Stranger', ['a1' => 5]);
    $observer = User::factory()->readOnly()->create();

    $this->actingAs($observer)->get(route('results.index'))->assertOk()->assertDontSee('Stranger');
    expect($this->actingAs($observer)->get(route('results.csv'))->getContent())->not->toContain('Stranger');

    AuditEvent::create(['action' => 'results.publish', 'subject_type' => 'results']);

    $this->actingAs($observer)->get(route('results.index'))->assertOk()->assertSee('Stranger');
    expect($this->actingAs($observer)->get(route('results.csv'))->getContent())->toContain('Stranger');
});

test('after publishing a delegation sees the full ranking and the filters work for any delegation', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Mine', ['a1' => 3]);
    ($w->add)($w->d2, 'Stranger', ['a1' => 5]);
    AuditEvent::create(['action' => 'results.publish', 'subject_type' => 'results']);
    $user = resultsMember($w->d1);

    $rows = resultsRows($user);
    expect($rows)->toHaveCount(2)->and($rows['Stranger']['rank'])->toBe(1)->and($rows['Mine']['rank'])->toBe(2);
    expect(resultsRows($user, ['delegation' => $w->d2->id]))->toHaveCount(1);
    $this->actingAs($user)->get(route('results.index', ['delegation' => $w->d2->id]))->assertOk()->assertSee('Stranger');
});

test('publishing is host-only and refused while pairs are unmoderated unless a reason is given', function () {
    $w = resultsWorld();
    $host = resultsHost();
    $member = resultsMember($w->d1, 'delegation-full');

    $this->actingAs($member)->post(route('results.publish'))->assertForbidden();
    $this->actingAs($member)->post(route('results.unpublish'), ['reason' => 'because'])->assertForbidden();
    expect(AuditEvent::whereIn('action', ['results.publish', 'results.unpublish'])->count())->toBe(0);

    $this->actingAs($host)->post(route('results.publish'))->assertSessionHas('error');
    expect(AuditEvent::whereIn('action', ['results.publish', 'results.unpublish'])->count())->toBe(0);

    $this->actingAs($host)->post(route('results.publish'), ['reason' => 'Late section, agreed with the jury'])->assertSessionHas('success');
    $event = AuditEvent::where('action', 'results.publish')->sole();
    expect($event->after['pending_pairs'])->toBe(4)->and($event->reason)->toContain('Late section')->and($event->actor_id)->toBe($host->id);

    $this->actingAs($host)->post(route('results.publish'))->assertSessionHas('error');
    expect(AuditEvent::whereIn('action', ['results.publish', 'results.unpublish'])->count())->toBe(1);
});

test('publishing without an override works once every pair is moderated, and unpublishing needs a reason', function () {
    $w = resultsWorld();
    foreach ([$w->d1, $w->d2] as $d) {
        ($w->moderate)($d, $w->a);
        ($w->moderate)($d, $w->b);
    }
    $host = resultsHost();

    $this->actingAs($host)->post(route('results.publish'))->assertSessionHas('success');
    expect(AuditEvent::where('action', 'results.publish')->sole()->after['pending_pairs'])->toBe(0)->and(ResultsPublication::isPublished())->toBeTrue();

    $this->actingAs($host)->post(route('results.unpublish'))->assertSessionHasErrors('reason');
    expect(ResultsPublication::isPublished())->toBeTrue();

    $this->actingAs($host)->post(route('results.unpublish'), ['reason' => 'A mark was misread'])->assertSessionHas('success');
    expect(ResultsPublication::isPublished())->toBeFalse()->and(AuditEvent::whereIn('action', ['results.publish', 'results.unpublish'])->count())->toBe(2);
    $this->actingAs($host)->post(route('results.unpublish'), ['reason' => 'again'])->assertSessionHas('error');
});

test('the csv carries the shown table and neutralises formulas in names', function () {
    $w = resultsWorld();
    $evil = ['=HYPERLINK("http://x","go")', '+1+1', '-2+3', '@SUM(A1)', "\tTabbed", ' =padded'];
    foreach ($evil as $i => $name) {
        ($w->add)($w->d1, $name, ['a1' => 5 - $i * 0.5]);
    }
    ($w->add)($w->d1, 'Plain, with "quotes"', ['a1' => 0.5]);

    $response = $this->actingAs(resultsHost())->get(route('results.csv'))->assertOk();
    $csv = $response->getContent();
    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toContain('results.csv');

    $lines = array_map('str_getcsv', array_filter(explode("\n", substr($csv, 3))));
    $header = array_shift($lines);
    expect($header)->toBe(['Rank', 'Student', 'Serial', 'Delegation', 'Section A', 'Section B', 'Total', 'Percent', 'Medal', 'Status']);
    foreach ($lines as $line) {
        expect(preg_match('/^[=+\-@\t\r]/', $line[1]))->toBe(0, "unsafe cell {$line[1]}");
    }
    $names = array_column($lines, 1);
    expect($names)->toContain("'=HYPERLINK(\"http://x\",\"go\")")->toContain("'+1+1")->toContain("'-2+3")->toContain("'@SUM(A1)")->toContain("'\tTabbed")->toContain("' =padded")->toContain('Plain, with "quotes"');
    expect($lines[0][0])->toBe('1')->and($lines[0][6])->toBe('5');
});

test('the page escapes hostile names', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, '<script>alert(1)</script>', ['a1' => 1]);

    $this->actingAs(resultsHost())->get(route('results.index'))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
});

test('the safe helper leaves ordinary and numeric text alone', function () {
    expect(ResultsExport::safe('Ana'))->toBe('Ana')->and(ResultsExport::safe(null))->toBe('')->and(ResultsExport::safe('a=b'))->toBe('a=b')->and(ResultsExport::safe('=1'))->toBe("'=1");
});

test('the pdf is a pdf that follows the same visibility', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Mine', ['a1' => 3]);
    ($w->add)($w->d2, 'Stranger', ['a1' => 5]);

    $own = $this->actingAs(resultsMember($w->d1))->get(route('results.pdf'));
    $own->assertOk();
    expect($own->headers->get('Content-Type'))->toContain('application/pdf')->and(substr($own->getContent(), 0, 4))->toBe('%PDF');

    $view = view('results.pdf', ['board' => ResultsBoard::build(resultsMember($w->d1))])->render();
    expect($view)->toContain('Mine')->not->toContain('Stranger');
    $this->actingAs(User::factory()->withoutRole()->create())->get(route('results.pdf'))->assertForbidden();
});

test('medal cut-offs follow the shares, ties never split across a boundary, and the default is off', function () {
    $w = resultsWorld();
    foreach (range(1, 20) as $i) {
        ($w->add)($w->d1, "S$i", ['b1' => 100 - $i]);
    }
    $host = resultsHost();

    expect(array_filter(array_column(resultsRows($host), 'medal')))->toBe([]);

    MedalRules::save(['enabled' => true, 'gold' => 8, 'silver' => 17, 'bronze' => 25, 'honourable_mention' => false]);
    $board = ResultsBoard::build($host);
    expect($board['medals']['cutoffs'])->toBe(['gold' => 2, 'silver' => 5, 'bronze' => 10]);
    $medals = collect($board['rows'])->groupBy('medal')->map->count();
    expect($medals['gold'])->toBe(2)->and($medals['silver'])->toBe(3)->and($medals['bronze'])->toBe(5);
    $last = collect($board['rows'])->last();
    expect($last['medal'])->toBeNull();

    $this->actingAs($host)->get(route('results.index'))->assertSee('gold 2, silver 5, bronze 10', false);
});

test('a tie on a medal boundary gives every tied student the better medal', function () {
    $w = resultsWorld();
    foreach ([10, 9, 9, 9, 1, 1, 1, 1, 1, 1] as $i => $total) {
        ($w->add)($w->d1, "T$i", ['b1' => $total]);
    }
    MedalRules::save(['enabled' => true, 'gold' => 20, 'silver' => 10, 'bronze' => 10, 'honourable_mention' => false]);

    $rows = resultsRows(resultsHost());

    expect($rows['T0']['medal'])->toBe('gold')->and($rows['T1']['rank'])->toBe(2)
        ->and(collect([$rows['T1'], $rows['T2'], $rows['T3']])->pluck('medal')->unique()->all())->toBe(['gold'])
        ->and($rows['T4']['medal'])->toBeNull();
});

test('honourable mention needs full marks on a question with a known maximum, and medals stay hidden from members before publishing', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Top', ['a1' => 5, 'a2' => 5]);
    ($w->add)($w->d1, 'Perfect on one', ['a1' => 5, 'a2' => 0]);
    ($w->add)($w->d1, 'Near', ['a1' => 4.5, 'a2' => 0.5]);
    ($w->add)($w->d1, 'Zero', ['a1' => 0]);
    MedalRules::save(['enabled' => true, 'gold' => 25, 'silver' => 0, 'bronze' => 0, 'honourable_mention' => true]);

    $rows = resultsRows(resultsHost());
    expect($rows['Top']['medal'])->toBe('gold')->and($rows['Perfect on one']['medal'])->toBe('honourable mention')
        ->and($rows['Near']['medal'])->toBeNull()->and($rows['Zero']['medal'])->toBeNull();

    ($w->moderate)($w->d1, $w->a);
    expect(collect(resultsRows(resultsMember($w->d1)))->pluck('medal')->filter()->all())->toBe([]);
});

test('only the host saves medal rules, and bad shares are refused', function () {
    $w = resultsWorld();
    $ok = ['enabled' => 1, 'gold' => 10, 'silver' => 20, 'bronze' => 30, 'honourable_mention' => 1];

    $this->actingAs(resultsMember($w->d1, 'delegation-full'))->post(route('results.medals'), $ok)->assertForbidden();
    expect(MedalRules::get()['enabled'])->toBeFalse();

    $host = resultsHost();
    $this->actingAs($host)->post(route('results.medals'), ['gold' => 60, 'silver' => 30, 'bronze' => 20])->assertSessionHasErrors('gold');
    $this->actingAs($host)->post(route('results.medals'), ['gold' => -1, 'silver' => 'x', 'bronze' => 1])->assertSessionHasErrors(['gold', 'silver']);
    expect(MedalRules::get()['enabled'])->toBeFalse();

    $this->actingAs($host)->post(route('results.medals'), $ok)->assertSessionHas('success');
    expect(MedalRules::get())->toBe(['enabled' => true, 'gold' => 10.0, 'silver' => 20.0, 'bronze' => 30.0, 'honourable_mention' => true]);
});

test('the delegation summary averages only students with marks', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'One', ['a1' => 4]);
    ($w->add)($w->d1, 'Two', ['a1' => 2]);
    ($w->add)($w->d1, 'None', []);

    $summary = ResultsBoard::build(resultsHost())['summary'];

    expect($summary)->toBe([['delegation' => 'Alpha Land', 'students' => 3, 'ranked' => 2, 'average' => 3.0, 'best' => 4.0]]);
});

test('results pages need a signed-in user with view', function () {
    $this->get(route('results.index'))->assertRedirect();
    $this->actingAs(User::factory()->withoutRole()->create())->get(route('results.index'))->assertForbidden();
});

test('the delegation filter shows the label with its code', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Mine', ['a1' => 3]);

    $filter = ResultsBoard::build(resultsHost())['delegations'];

    expect($filter[$w->d1->id])->toBe($w->d1->label)->and($filter[$w->d1->id])->toContain('('.$w->d1->code.')');
    $this->actingAs(resultsHost())->get(route('results.index'))->assertOk()->assertSee($w->d1->label);
});

test('moderation states on the results page are translated', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Mine', ['a1' => 3]);

    $host = resultsHost();
    $host->forceFill(['locale' => 'fr'])->save();
    $this->actingAs($host)->get(route('results.index'))->assertOk()->assertSee('(ouvert)')->assertDontSee('(open)');
});

function xlsxRows(string $bytes): array
{
    $path = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($path, $bytes);
    $reader = new Reader;
    $reader->open($path);
    $rows = [];
    foreach ($reader->getSheetIterator() as $sheet) {
        foreach ($sheet->getRowIterator() as $row) {
            $rows[] = $row->toArray();
        }
    }
    $reader->close();
    unlink($path);

    return $rows;
}

test('the xlsx is a valid workbook whose rows match the csv', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, 'Ann', ['a1' => 5]);
    ($w->add)($w->d1, 'Bob', ['a1' => 2.5]);

    $response = $this->actingAs(resultsHost())->get(route('results.xlsx'))->assertOk();
    expect($response->headers->get('Content-Type'))->toContain('spreadsheetml.sheet')
        ->and($response->headers->get('Content-Disposition'))->toContain('results.xlsx')
        ->and(substr($response->getContent(), 0, 2))->toBe('PK');
    $zip = new ZipArchive;
    $path = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($path, $response->getContent());
    expect($zip->open($path))->toBeTrue();
    $zip->close();
    unlink($path);

    $csv = array_map('str_getcsv', array_filter(explode("\n", substr($this->actingAs(resultsHost())->get(route('results.csv'))->getContent(), 3))));
    $xlsx = xlsxRows($response->getContent());
    expect($xlsx)->toHaveCount(count($csv));
    foreach ($csv as $i => $line) {
        expect(array_map('strval', $xlsx[$i]))->toBe(array_map('strval', $line));
    }
});

test('the xlsx stores hostile names as string cells', function () {
    $w = resultsWorld();
    ($w->add)($w->d1, '=HYPERLINK("http://x","go")', ['a1' => 5]);

    $bytes = $this->actingAs(resultsHost())->get(route('results.xlsx'))->assertOk()->getContent();
    $path = tempnam(sys_get_temp_dir(), 'xl');
    file_put_contents($path, $bytes);
    $zip = new ZipArchive;
    $zip->open($path);
    $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
    $zip->close();
    unlink($path);
    expect($sheet)->not->toContain('<f>')->and($sheet)->toContain('HYPERLINK');
    expect(array_column(xlsxRows($bytes), 1))->toContain('=HYPERLINK("http://x","go")');
    expect(preg_match('/<c [^>]*t="inlineStr"[^>]*><is><t[^>]*>=HYPERLINK/', $sheet))->toBe(1);
});

test('the xlsx needs a login', function () {
    $this->get(route('results.xlsx'))->assertRedirect(route('login'));
});

test('export URLs answer 404 or 422 for a bad delegation and ignore a bad sort instead of returning the results page', function () {
    $host = resultsHost();

    foreach (['results.csv', 'results.xlsx', 'results.pdf'] as $route) {
        $this->actingAs($host)->get(route($route, ['delegation' => 99999]))->assertNotFound();
        $this->actingAs($host)->get(route($route, ['delegation' => 'abc']))->assertStatus(422)->assertSessionHasNoErrors();
        $this->actingAs($host)->get(route($route, ['section' => 'abc']))->assertStatus(422);
        $this->actingAs($host)->get(route($route, ['sort' => 'bogus', 'dir' => 'sideways']))->assertOk()->assertHeader('content-disposition');
    }
    $this->actingAs($host)->get(route('results.index', ['delegation' => 99999]))->assertNotFound();
});
