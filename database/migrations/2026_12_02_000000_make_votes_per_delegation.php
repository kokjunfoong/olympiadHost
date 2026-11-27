<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Copy and swap, so existing duplicates cannot make the unique index fail. When a delegation voted more
        // than once in a poll the earliest vote counts: timed rows by created_at then id, then untimed rows by id,
        // then the legacy options.voter_id lists (no time recorded) in option order.
        $candidates = [];
        foreach (DB::table('votes')->orderByRaw('created_at is null')->orderBy('created_at')->orderBy('id')->get() as $row) {
            $candidates[] = [(int) $row->option_id, (int) $row->user_id, $row->created_at];
        }
        foreach (DB::table('options')->whereNotNull('voter_id')->orderBy('id')->get(['id', 'voter_id']) as $option) {
            foreach (array_filter(explode(',', (string) $option->voter_id), 'strlen') as $userId) {
                $candidates[] = [(int) $option->id, (int) $userId, null];
            }
        }

        Schema::dropIfExists('votes');
        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->cascadeOnDelete();
            $table->foreignId('option_id')->constrained()->cascadeOnDelete();
            $table->foreignId('delegation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['poll_id', 'delegation_id']);
        });

        $pollOf = DB::table('options')->pluck('poll_id', 'id');
        $kept = $noDelegation = $duplicates = 0;
        $seen = [];
        foreach ($candidates as [$optionId, $userId, $at]) {
            $pollId = $pollOf[$optionId] ?? null;
            $user = $pollId ? User::find($userId) : null;
            $delegationId = $user?->votingDelegationId();
            if (! $delegationId) {
                $noDelegation++;

                continue;
            }
            if (isset($seen[$pollId][$delegationId])) {
                $duplicates++;

                continue;
            }
            $seen[$pollId][$delegationId] = true;
            DB::table('votes')->insert([
                'poll_id' => $pollId, 'option_id' => $optionId, 'delegation_id' => $delegationId,
                'user_id' => $userId, 'created_at' => $at ?? now(), 'updated_at' => $at ?? now(),
            ]);
            $kept++;
        }

        Schema::table('options', fn (Blueprint $table) => $table->dropColumn('voter_id'));

        Log::info("votes per delegation: kept $kept, dropped $duplicates as a second vote of a delegation, dropped $noDelegation by users with no delegation");
        if ($duplicates || $noDelegation) {
            fwrite(STDERR, "votes per delegation: kept $kept, dropped $duplicates second votes of a delegation (earliest kept), dropped $noDelegation votes by users with no delegation\n");
        }
    }

    public function down(): void
    {
        Schema::table('options', fn (Blueprint $table) => $table->string('voter_id')->nullable());
        foreach (DB::table('votes')->orderBy('id')->get() as $vote) {
            $current = (string) DB::table('options')->where('id', $vote->option_id)->value('voter_id');
            DB::table('options')->where('id', $vote->option_id)->update(['voter_id' => $current === '' ? (string) $vote->user_id : "$current,{$vote->user_id}"]);
        }

        Schema::dropIfExists('votes');
        Schema::create('votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('option_id')->constrained()->onDelete('cascade');
            $table->timestamps();
        });
    }
};
