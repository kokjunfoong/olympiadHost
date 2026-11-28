<?php

use App\Models\Delegation;
use App\Models\Poll;
use App\Models\Question;
use App\Models\Section;
use App\Models\Student;
use App\Support\Simulation\SimClient;
use App\Support\Simulation\TournamentScenario;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Support\QueryCounter;

ini_set('memory_limit', '1G');

afterEach(function () {
    foreach (File::directories(public_path('pdfs')) as $dir) {
        File::deleteDirectory($dir);
    }
});

function pageQueryCounts(int $countries, int $studentsPer, int $sections, int $questions): array
{
    Storage::fake('public');
    $client = SimClient::make(app());
    $scenario = new TournamentScenario($client, countries: $countries, studentsPer: $studentsPer, sectionCount: $sections, questionsPer: $questions);
    $scenario->run();

    $host = $scenario->host;
    $delegation = Delegation::orderBy('id')->first();
    $section = Section::orderBy('id')->first();
    $question = Question::orderBy('id')->first();
    $poll = Poll::orderBy('id')->first();
    $student = Student::orderBy('id')->first();

    $pages = [
        'dashboard' => '/dashboard',
        'sections' => '/sections',
        'section show' => "/sections/{$section->id}",
        'showcase' => '/showcase',
        'moderation index' => '/moderation',
        'moderation sections' => "/moderation/{$delegation->id}/sections",
        'moderation show' => "/moderation/{$delegation->id}/{$section->id}",
        'students' => '/students',
        'student show' => "/students/{$student->id}",
        'results' => '/results',
        'voting' => '/voting',
        'voting show' => $poll ? "/voting/{$poll->id}" : '/voting',
        'comments' => '/comments',
        'comments section' => "/comments/{$section->id}",
        'comment show' => "/comment/{$question->id}",
        'translation' => '/translation',
        'audit' => '/admin/audit',
        'users' => '/users',
        'ui translations' => '/admin/translations',
    ];

    $counts = [];
    foreach ($pages as $name => $uri) {
        [, $counts[$name]] = QueryCounter::count(fn () => $client->send("host opens $name", $host, 'GET', $uri, expect: 200));
    }

    return $counts;
}

const QUERY_COUNT_FILE = 'olym-query-counts.json';

it('measures the page query counts on a small tournament', function () {
    file_put_contents(sys_get_temp_dir().'/'.QUERY_COUNT_FILE, json_encode(pageQueryCounts(2, 2, 2, 2)));
    expect(true)->toBeTrue();
})->group('simulation');

it('keeps each page query count flat when the tournament doubles', function () {
    $small = json_decode(file_get_contents(sys_get_temp_dir().'/'.QUERY_COUNT_FILE), true);
    $large = pageQueryCounts(4, 4, 4, 3);

    $grown = [];
    foreach ($large as $page => $n) {
        if ($n > $small[$page] + 2) {
            $grown[] = "$page: {$small[$page]} -> $n";
        }
    }
    expect($grown)->toBe([]);
})->group('simulation');
