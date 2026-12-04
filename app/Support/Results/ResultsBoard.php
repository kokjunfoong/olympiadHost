<?php

namespace App\Support\Results;

use App\Models\Delegation;
use App\Models\MarkModeration;
use App\Models\Question;
use App\Models\Section;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The ranking, built for one viewer. Visibility is decided here and nowhere
 * else, so the page, the CSV and the PDF cannot disagree:
 *  - a user with manage-exam on every delegation (host, admin) sees all marks, always;
 *  - once the results are published, everyone holding `view` sees every delegation;
 *  - before that, a delegation member sees only their own delegations, only the
 *    sections already moderated, ranked among those students alone, no medals.
 * Marks are summed in hundredths so equal totals compare exactly.
 */
final class ResultsBoard
{
    public const SORTS = ['rank', 'name', 'delegation', 'total', 'percent'];

    /** Delegations whose students this user may see, and whether that is everything. */
    public static function visibleDelegationIds(User $user, bool $published): array
    {
        $ids = Delegation::orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($user->isGloballyGranted('manage-exam') || ($published && $user->hasPermissionIn('view'))) {
            return $ids;
        }

        return array_values(array_filter($ids, fn (int $id) => $user->hasPermissionIn('view', $id) && $user->isMemberOf($id)));
    }

    /**
     * @param  array{delegation?:?int,section?:?int,sort?:?string,dir?:?string}  $options
     * @return array<string,mixed>
     */
    public static function build(User $user, array $options = []): array
    {
        $published = ResultsPublication::isPublished();
        $host = $user->isGloballyGranted('manage-exam');
        $full = $host || $published;
        $visible = self::visibleDelegationIds($user, $published);

        $filterDelegation = $options['delegation'] ?? null;
        abort_if($filterDelegation !== null && ! in_array((int) $filterDelegation, $visible, true), $host ? 404 : 403, 'You cannot see the results of that delegation.');
        $filterSection = $options['section'] ?? null;
        $sections = Section::official()->orderBy('id')->get(['id', 'title']);
        abort_if($filterSection !== null && ! $sections->contains('id', (int) $filterSection), 404);
        $scored = $filterSection !== null ? [(int) $filterSection] : $sections->pluck('id')->map(fn ($i) => (int) $i)->all();

        $states = MarkModeration::all()->mapWithKeys(fn ($m) => [$m->delegation_id.'-'.$m->section_id => $m->state]);
        $questions = Question::whereIn('section_id', $scored)->get(['id', 'section_id', 'max_marks'])->keyBy('id');
        $maxOfSection = [];
        foreach ($questions as $q) {
            if ($q->max_marks !== null) {
                $maxOfSection[(int) $q->section_id] = ($maxOfSection[(int) $q->section_id] ?? 0) + self::cents($q->max_marks);
            }
        }

        $students = Student::with('delegation:id,name,code,country_code')->whereIn('delegation_id', $visible)->orderBy('id')->get();
        $marks = [];
        foreach (DB::table('marks')->whereIn('student_id', $students->pluck('id'))->whereIn('question_id', $questions->keys())->get(['student_id', 'question_id', 'marks']) as $m) {
            $marks[$m->student_id][$m->question_id] = self::cents($m->marks);
        }

        $rows = [];
        foreach ($students as $s) {
            $row = self::row($s, $marks[$s->id] ?? [], $scored, $questions, $maxOfSection, $states, $full, $published);
            $rows[] = $row;
        }

        $ranked = array_values(array_filter($rows, fn ($r) => $r['cents'] !== null));
        usort($ranked, fn ($a, $b) => $b['cents'] <=> $a['cents']);
        $rankOf = [];
        $position = 0;
        $lastCents = null;
        $lastRank = 0;
        foreach ($ranked as $r) {
            $position++;
            if ($r['cents'] !== $lastCents) {
                $lastRank = $position;
                $lastCents = $r['cents'];
            }
            $rankOf[$r['student_id']] = $lastRank;
        }

        $rules = MedalRules::get();
        $cutoffs = MedalRules::cutoffs($rules, count($ranked));
        $medals = $rules['enabled'] && $full && $filterSection === null;

        foreach ($rows as &$r) {
            $r['rank'] = $rankOf[$r['student_id']] ?? null;
            $r['medal'] = null;
            if ($medals && $r['rank'] !== null && $r['cents'] > 0) {
                $r['medal'] = MedalRules::medalFor($r['rank'], $cutoffs)
                    ?? ($rules['honourable_mention'] && $r['full_mark'] ? 'honourable mention' : null);
            }
            $r['total'] = $r['cents'] === null ? null : $r['cents'] / 100.0;
        }
        unset($r);

        if ($filterDelegation !== null) {
            $rows = array_values(array_filter($rows, fn ($r) => $r['delegation_id'] === (int) $filterDelegation));
        }

        return [
            'published' => $published,
            'host' => $host,
            'full' => $full,
            'provisional' => ! $published || collect($rows)->contains('provisional', true),
            'sections' => $sections->map(fn ($s) => ['id' => (int) $s->id, 'title' => $s->title])->all(),
            'scored' => $scored,
            'delegations' => Delegation::whereIn('id', $visible)->orderBy('name')->get()->mapWithKeys(fn ($d) => [$d->id => $d->label])->all(),
            'rows' => self::sorted($rows, $options['sort'] ?? 'rank', $options['dir'] ?? 'asc'),
            'summary' => self::summary($rows),
            'ranked' => count($ranked),
            'medals' => ['enabled' => $medals, 'rules' => $rules, 'cutoffs' => $cutoffs],
        ];
    }

    private static function row(Student $s, array $own, array $scored, $questions, array $maxOfSection, $states, bool $full, bool $published): array
    {
        $cells = [];
        $total = null;
        $num = 0;
        $den = 0;
        $anyOpen = false;
        $fullMark = false;
        foreach ($scored as $sectionId) {
            $state = $states[$s->delegation_id.'-'.$sectionId] ?? MarkModeration::OPEN;
            $shown = $full || $state === MarkModeration::MODERATED;
            $anyOpen = $anyOpen || $state !== MarkModeration::MODERATED;
            $cell = ['state' => $state, 'shown' => $shown, 'marks' => null, 'percent' => null];
            if ($shown) {
                $sum = null;
                $sectionNum = 0;
                foreach ($questions as $q) {
                    if ((int) $q->section_id !== $sectionId || ! isset($own[$q->id])) {
                        continue;
                    }
                    $sum = ($sum ?? 0) + $own[$q->id];
                    if ($q->max_marks !== null) {
                        $sectionNum += $own[$q->id];
                        $fullMark = $fullMark || ($q->max_marks > 0 && $own[$q->id] >= self::cents($q->max_marks));
                    }
                }
                if ($sum !== null) {
                    $cell['marks'] = $sum / 100.0;
                    $total = ($total ?? 0) + $sum;
                    if (($maxOfSection[$sectionId] ?? 0) > 0) {
                        $cell['percent'] = round(100 * $sectionNum / $maxOfSection[$sectionId], 1);
                        $num += $sectionNum;
                        $den += $maxOfSection[$sectionId];
                    }
                }
            }
            $cells[$sectionId] = $cell;
        }

        return [
            'student_id' => (int) $s->id, 'name' => $s->name, 'serial' => $s->serialNo,
            'delegation_id' => (int) $s->delegation_id, 'delegation' => $s->delegation->display_name, 'delegation_code' => $s->delegation->code,
            'sections' => $cells, 'cents' => $total,
            'percent' => $den > 0 ? round(100 * $num / $den, 1) : null,
            'provisional' => ! $published || $anyOpen,
            'full_mark' => $fullMark,
        ];
    }

    private static function sorted(array $rows, string $sort, string $dir): array
    {
        $sort = in_array($sort, self::SORTS, true) ? $sort : 'rank';
        $sign = $dir === 'desc' ? -1 : 1;
        $key = fn ($r) => match ($sort) {
            'name' => mb_strtolower((string) $r['name']),
            'delegation' => mb_strtolower($r['delegation']),
            'total' => $r['total'],
            'percent' => $r['percent'],
            default => $r['rank'],
        };
        usort($rows, function ($a, $b) use ($key, $sign) {
            [$x, $y] = [$key($a), $key($b)];
            if ($x === null || $y === null) {
                return ($x === null) <=> ($y === null) ?: $a['student_id'] <=> $b['student_id'];
            }

            return ($x <=> $y) * $sign ?: ($a['rank'] ?? PHP_INT_MAX) <=> ($b['rank'] ?? PHP_INT_MAX) ?: $a['student_id'] <=> $b['student_id'];
        });

        return $rows;
    }

    private static function summary(array $rows): array
    {
        $by = [];
        foreach ($rows as $r) {
            $d = &$by[$r['delegation_id']];
            $d ??= ['delegation' => $r['delegation'], 'students' => 0, 'ranked' => 0, 'sum' => 0, 'best' => null];
            $d['students']++;
            if ($r['cents'] !== null) {
                $d['ranked']++;
                $d['sum'] += $r['cents'];
                $d['best'] = max($d['best'] ?? 0, $r['cents']);
            }
            unset($d);
        }

        return array_values(array_map(fn ($d) => [
            'delegation' => $d['delegation'], 'students' => $d['students'], 'ranked' => $d['ranked'],
            'average' => $d['ranked'] ? round($d['sum'] / $d['ranked'] / 100.0, 2) : null,
            'best' => $d['best'] === null ? null : $d['best'] / 100.0,
        ], $by));
    }

    private static function cents(float|string|int $value): int
    {
        return (int) round((float) $value * 100);
    }
}
