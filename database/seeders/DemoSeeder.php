<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Comment;
use App\Models\Delegation;
use App\Models\Option;
use App\Models\Poll;
use App\Models\Question;
use App\Models\Student;
use App\Models\Translation;
use App\Models\User;
use App\Models\Vote;
use Database\Seeders\Demo\DemoContent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Sample olympiad for local demos: `php artisan db:seed --class=DemoSeeder`.
 * Every account's password is "password". The problems, front pages, translations, marks and PDFs
 * come from Demo\DemoContent.
 */
class DemoSeeder extends Seeder
{
    /** Generate the master and translation PDFs while seeding (olym:demo turns this on; tests leave it off). */
    public function __construct(public bool $pdfs = false) {}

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

        foreach ($delegations as $delegation) {
            foreach (range(1, 3) as $n) {
                Student::factory()->create(['delegation_id' => $delegation->id, 'serialNo' => "{$delegation->tag}-$n"]);
            }
        }

        (new DemoContent($this->pdfs))->run();

        $first = Question::where('title', 'Projectile on an incline')->firstOrFail();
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
            Vote::create(['poll_id' => $poll->id, 'option_id' => $yes->id, 'delegation_id' => $voting->id, 'user_id' => $voting->leader->id]);
        }

        Poll::create([
            'user_id' => $host->id,
            'title' => 'Allow non-programmable calculators?',
            'description' => 'Draft for the next leaders meeting.',
            'state' => 'draft',
            'end_time' => now()->addWeek(),
        ]);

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
