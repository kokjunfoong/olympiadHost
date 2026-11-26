<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The app expects users.team, questions.description/content and the
// questions_logs table, but no earlier migration creates them. Every step is
// guarded so databases that already have them are left untouched.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'team')) {
            Schema::table('users', function (Blueprint $table) {
                $table->string('team')->nullable();
            });
        }

        Schema::table('questions', function (Blueprint $table) {
            if (!Schema::hasColumn('questions', 'description')) {
                $table->text('description')->nullable();
            }
            if (!Schema::hasColumn('questions', 'content')) {
                $table->longText('content')->nullable();
            }
        });

        if (!Schema::hasTable('questions_logs')) {
            Schema::create('questions_logs', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->onDelete('cascade');
                $table->unsignedBigInteger('question_id')->nullable();
                $table->string('operation');
                $table->text('original_content')->nullable();
                $table->text('updated_content')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
    }
};
