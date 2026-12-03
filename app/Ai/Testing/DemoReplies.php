<?php

namespace App\Ai\Testing;

use Illuminate\Support\Facades\Route;

/** The canned replies of DemoTransport, one method per feature. Every reply is plainly a sample. */
final class DemoReplies
{
    public static function translation(string $system, string $prompt, string $model): string
    {
        preg_match('/into (.+?)\./', $system, $m);
        $language = trim($m[1] ?? 'the target language');
        $source = trim((string) preg_replace('/^(?:Use these translations for these terms:\n(?:.*\n)*?\n)?Translate the following (?:from .+? )?into .+?:/s', '', $prompt, 1));
        $note = match (true) {
            str_contains($model, 'claude') => ' (formal register)',
            str_contains($model, 'gemini') => ' (literal)',
            default => ' (concise)',
        };
        $tag = "[$language sample draft$note] ";

        return preg_match('/^<p[^>]*>/', $source, $tagStart) ? $tagStart[0].$tag.substr($source, strlen($tagStart[0])) : $tag.$source;
    }

    public static function critique(string $prompt): string
    {
        preg_match('/New Translation:\n(.*?)\n\nComments and Suggestions:/s', $prompt, $m);
        $words = str_word_count(strip_tags($m[1] ?? ''));

        return "The new translation (about $words words) follows the original closely and reads fluently. Terminology is consistent with the earlier draft, and the sentence structure stays natural for the target language.\n\n"
            .'Two points to check: units and symbols should stay exactly as in the original, and any term that the original translation rendered differently deserves a deliberate choice rather than a silent change. '
            .'Consider whether the instructions to the students are phrased as clearly as in the source.';
    }

    public static function commentGroups(string $prompt): string
    {
        $body = explode("\nPlease output", $prompt)[0];
        preg_match_all('/^- \[(\d+)\] (.+)$/m', $body, $m);
        $comments = [];
        foreach ($m[1] as $i => $id) {
            $comments[(int) $id] = trim($m[2][$i]);
        }

        $themes = [
            'Clarity of wording' => ['/unclear|ambig|confus|wording|clear|vague|understand|phrase|typo|spelling|grammar/i', 'Comments about wording that could be read in more than one way.'],
            'Difficulty and time' => ['/hard|difficult|easy|time|long|short|level|too much|advanced|simple/i', 'Comments about how demanding the question is for the time given.'],
            'Marking and scope' => ['/mark|point|score|grade|scheme|answer|unit|data|figure|diagram|missing/i', 'Comments about the marking scheme and what the question expects.'],
        ];
        $groups = array_fill_keys(array_keys($themes), []);
        $rest = [];
        foreach ($comments as $id => $c) {
            foreach ($themes as $name => [$regex]) {
                if (preg_match($regex, $c)) {
                    $groups[$name][$id] = $c;

                    continue 2;
                }
            }
            $rest[$id] = $c;
        }
        $names = array_keys($groups);
        $n = 0;
        foreach ($rest as $id => $c) {
            $groups[$names[$n++ % count($names)]][$id] = $c;
        }

        $groups = array_filter($groups);
        if (count($groups) < 2 && count($comments) >= 2) {
            $half = (int) ceil(count($comments) / 2);
            $groups = ['Clarity of wording' => array_slice($comments, 0, $half, true), 'Difficulty and time' => array_slice($comments, $half, null, true)];
        }

        $out = [];
        foreach ($groups as $name => $items) {
            $out[] = ['title' => $name, 'summary' => $themes[$name][1], 'comment_ids' => array_keys($items)];
        }

        return json_encode(['groups' => $out, 'suggestion' => 'State the data and units explicitly, split any multi-part instruction into numbered steps, and show the mark allocation next to each part so the difficulty is clear to students and graders alike.']);
    }

    public static function help(string $prompt): string
    {
        $question = mb_strtolower(trim(substr($prompt, (int) strrpos($prompt, "Question:\n") + 10)));
        $link = fn (string $label, string $route) => Route::has($route) ? "[$label](".route($route, [], false).')' : "**$label**";

        return match (true) {
            (bool) preg_match('/translat|draft|critique|compare|language/', $question) => 'Open '.$link('Translations', 'translation.index')." and pick your delegation's translation, then a question. In the editor you can write the draft side by side with the original. "
                .'With the translate permission you also see **Generate AI Translation** (it drafts a translation and a short critique) and **Compare models** (the same draft from two or three models). Save when you are happy; a final translation is locked until reopened.',
            (bool) preg_match('/vote|voting|poll|ballot/', $question) => 'Voting lives under '.$link('Voting', 'voting.index').'. Open the poll, pick your delegation\'s option and confirm; the tally updates live for everyone watching. '
                .'Only one vote per delegation counts, and the host can open or close a poll from its manage page.',
            (bool) preg_match('/result|rank|medal|csv|pdf|export/', $question) => 'Rankings, medals and exports are on '.$link('Results', 'results.index').'. You can filter by delegation, and the **CSV** and **PDF** buttons export the table as shown. '
                .'Results are only complete once all marks are moderated.',
            (bool) preg_match('/mark|grade|moderat|score|answer sheet|read/', $question) => 'Marks are entered under '.$link('Moderation', 'moderation.index').'. Choose a delegation and section, enter or correct the marks and submit them; the host then moderates and the section locks. '
                .'If AI answer reading is on, **Read answer sheet** suggests marks from an uploaded sheet, but a human always confirms them. Needs the grade permission on the delegation.',
            default => 'I can help with using this site: translations, voting, marks and moderation, and results. Start from the '.$link('Showcase', 'showcase').' page, which links an example of each, or the '.$link('Dashboard', 'dashboard')
                .'. Tell me what you want to do, for example "how do I finalise a translation?", and I will point you to the page and the permission it needs.',
        };
    }

    public static function reading(string $prompt): string
    {
        $json = substr($prompt, (int) strpos($prompt, '['));
        $json = substr($json, 0, (int) strrpos($json, ']') + 1);
        $questions = json_decode($json, true) ?: [];

        $answers = [];
        foreach ($questions as $q) {
            $id = (int) $q['question_id'];
            $max = $q['max_marks'] ?? null;
            $share = [0.9, 0.75, 1.0, 0.5, 0.8][$id % 5];
            $mark = $max === null ? null : floor((float) $max * $share * 2) / 2;
            $title = trim((string) ($q['title'] ?? '')) ?: "Question $id";
            $answers[] = [
                'question_id' => $id,
                'transcription' => "Sample transcription for $title: from the given data, $\\Delta E = m c \\Delta T$, so the result is $\\Delta E \\approx 4.2\\,\\mathrm{kJ}$. Therefore the answer is 4.2 kJ.",
                'suggested_mark' => $mark,
                'confidence' => [0.92, 0.78, 0.85, 0.66, 0.88][$id % 5],
                'reasoning' => 'The method is correct and the final value is stated with its unit; one intermediate step is hard to read.',
            ];
        }

        return json_encode(['answers' => $answers], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
