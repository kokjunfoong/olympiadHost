<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Comment;
use App\Models\Delegation;
use App\Models\Mark;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use App\Models\QuestionTranslation;
use App\Models\Section;
use App\Models\Student;
use App\Models\Translation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Sample olympiad for local demos: `php artisan db:seed --class=DemoSeeder`.
 * Every account's password is "password".
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        $host = User::create(['name' => 'Olivia Host', 'email' => 'host@demo.test', 'password' => $password, 'role_id' => Role::Host->value, 'team' => null]);
        User::create(['name' => 'Adam Admin', 'email' => 'admin@demo.test', 'password' => $password, 'role_id' => Role::Admin->value, 'team' => null]);

        $delegations = collect([
            ['Malaysia', 'MYS', 'Malay'],
            ['France', 'FRA', 'French'],
            ['Japan', 'JPN', 'Japanese'],
        ])->map(function ($d) use ($password) {
            [$name, $tag, $language] = $d;
            $delegation = Delegation::create(['name' => $name, 'tag' => $tag]);
            $slug = strtolower($tag);
            $delegation->leader = User::create(['name' => "$name Leader", 'email' => "leader.$slug@demo.test", 'password' => $password, 'role_id' => Role::Leader->value, 'team' => $name]);
            User::create(['name' => "$name Examiner", 'email' => "examiner.$slug@demo.test", 'password' => $password, 'role_id' => Role::Examiner->value, 'team' => $name]);
            $delegation->translation = Translation::create(['language' => $language, 'delegation_id' => $delegation->id]);

            return $delegation;
        });

        $sections = [
            'Mechanics' => [
                'Projectile on an incline' => '<p>A ball is launched with speed <em>v</em> at angle &theta; above an incline of angle &alpha;. Find the range measured along the incline.</p>',
                'Rotating rod' => '<p>A uniform rod of length <em>L</em> pivots freely about one end. Released horizontally, find its angular speed when vertical.</p>',
            ],
            'Electromagnetism' => [
                'Charged ring' => '<p>Find the electric field on the axis of a ring of radius <em>R</em> carrying total charge <em>Q</em>.</p>',
                'RC circuit' => '<p>A capacitor <em>C</em> discharges through resistor <em>R</em>. After what time has half its energy been dissipated?</p>',
            ],
        ];

        $questions = collect();
        foreach ($sections as $title => $items) {
            $section = Section::create(['title' => $title, 'description' => "Theory problems on $title."]);
            foreach ($items as $qTitle => $content) {
                $question = Question::create(['section_id' => $section->id, 'title' => $qTitle, 'description' => '10 points', 'content' => $content]);
                $questions->push($question);
                foreach ($delegations as $delegation) {
                    QuestionTranslation::create([
                        'question_id' => $question->id,
                        'translation_id' => $delegation->translation->id,
                        'content' => $delegation->name === 'France' ? "<p>[FR] $qTitle — traduction en cours.</p>" : '',
                    ]);
                }
            }
        }

        $first = $questions->first();
        foreach ([
            [$delegations[0]->leader, 'Should the answer be given in terms of g, or should we use 9.81 m/s²?'],
            [$delegations[1]->leader, 'Please state whether air resistance is neglected.'],
            [$delegations[2]->leader, 'The figure does not show the direction of the angle θ.'],
            [$host, 'Air resistance will be stated as negligible in the final version.'],
        ] as [$user, $text]) {
            Comment::create(['user_id' => $user->id, 'question_id' => $first->id, 'content' => $text]);
        }

        $poll = Poll::create([
            'user_id' => $host->id,
            'title' => 'Accept the revised wording of "Projectile on an incline"?',
            'description' => 'The revision states that air resistance is negligible.',
            'state' => 'live',
            'end_time' => now()->addDays(2),
        ]);
        $yes = Option::create(['poll_id' => $poll->id, 'name' => 'Accept']);
        Option::create(['poll_id' => $poll->id, 'name' => 'Reject']);
        Option::create(['poll_id' => $poll->id, 'name' => 'Abstain']);
        foreach ([$delegations[0], $delegations[1]] as $voting) {
            \App\Models\Vote::create(['poll_id' => $poll->id, 'option_id' => $yes->id, 'delegation_id' => $voting->id, 'user_id' => $voting->leader->id]);
        }

        Poll::create([
            'user_id' => $host->id,
            'title' => 'Allow non-programmable calculators?',
            'description' => 'Draft for the next leaders meeting.',
            'state' => 'draft',
            'end_time' => now()->addWeek(),
        ]);

        foreach ($delegations as $delegation) {
            foreach (range(1, 3) as $n) {
                $student = Student::create([
                    'delegation_id' => $delegation->id,
                    'name' => "{$delegation->tag} Student $n",
                    'serialNo' => "{$delegation->tag}-$n",
                ]);
                foreach ($questions as $i => $question) {
                    Mark::create(['student_id' => $student->id, 'question_id' => $question->id, 'marks' => (($n * 3 + $i * 2) % 10) + 0.5]);
                }
            }
        }

        // Per-delegation grants: two US test delegations and a read-only login.
        $usa = collect([10, 11])->mapWithKeys(fn ($n) => [$n => Delegation::create(['name' => "United States $n", 'tag' => 'USA', 'number' => $n])]);
        foreach ($usa as $delegation) {
            Translation::create(['language' => 'English (US)', 'delegation_id' => $delegation->id]);
        }
        foreach ([
            ['Rita Readonly', 'readonly@demo.test', 'read-only', null],
            ['USA-10 Grader', 'grader.usa10@demo.test', 'grader', $usa[10]],
            ['USA-10 Translator', 'translator.usa10@demo.test', 'translator', $usa[10]],
            ['USA-10 Full (no question setting)', 'full.usa10@demo.test', 'delegation-full', $usa[10]],
            ['USA-11 Leader', 'leader.usa11@demo.test', 'leader', $usa[11]],
        ] as [$name, $email, $bundle, $delegation]) {
            User::create(['name' => $name, 'email' => $email, 'password' => $password])->grantRole($bundle, $delegation);
        }
    }
}
