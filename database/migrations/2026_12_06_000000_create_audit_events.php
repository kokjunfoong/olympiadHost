<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            // No foreign keys: the trail must outlive the users and delegations it names.
            $table->unsignedBigInteger('actor_id')->nullable()->index();
            $table->string('actor_name')->nullable();
            $table->string('action', 60)->index();
            $table->string('subject_type', 40);
            $table->string('subject_id', 64)->nullable();
            $table->unsignedBigInteger('delegation_id')->nullable()->index();
            $table->json('before')->nullable();
            $table->json('after')->nullable();
            $table->string('reason', 255)->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        if (Schema::hasTable('mark_moderation_events')) {
            foreach (DB::table('mark_moderation_events')->orderBy('id')->get() as $e) {
                DB::table('audit_events')->insert([
                    'actor_id' => $e->user_id, 'actor_name' => $e->user_id ? DB::table('users')->where('id', $e->user_id)->value('name') : null,
                    'action' => 'moderation.state', 'subject_type' => 'moderation', 'subject_id' => (string) $e->section_id,
                    'delegation_id' => $e->delegation_id,
                    'before' => json_encode(['state' => $e->from_state]), 'after' => json_encode(['state' => $e->to_state]),
                    'reason' => $e->reason, 'created_at' => $e->created_at,
                ]);
            }
            Schema::drop('mark_moderation_events');
        }

        if (Schema::hasTable('results_publication_events')) {
            foreach (DB::table('results_publication_events')->orderBy('id')->get() as $e) {
                $publish = $e->action === 'published';
                DB::table('audit_events')->insert([
                    'actor_id' => $e->user_id, 'actor_name' => $e->user_id ? DB::table('users')->where('id', $e->user_id)->value('name') : null,
                    'action' => $publish ? 'results.publish' : 'results.unpublish', 'subject_type' => 'results',
                    'before' => json_encode(['published' => ! $publish]), 'after' => json_encode(['published' => $publish, 'pending_pairs' => (int) $e->pending_pairs]),
                    'reason' => $e->reason, 'created_at' => $e->created_at,
                ]);
            }
            Schema::drop('results_publication_events');
        }
    }

    public function down(): void
    {
        Schema::create('mark_moderation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delegation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_state');
            $table->string('to_state');
            $table->string('reason')->nullable();
            $table->timestamps();
        });
        Schema::create('results_publication_events', function (Blueprint $table) {
            $table->id();
            $table->string('action');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reason')->nullable();
            $table->unsignedInteger('pending_pairs')->default(0);
            $table->timestamps();
        });
        Schema::dropIfExists('audit_events');
    }
};
