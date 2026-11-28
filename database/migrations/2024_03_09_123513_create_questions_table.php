<?php

// database/migrations/*_create_questions_table.php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CreateQuestionsTable extends Migration
{
    /** The name this migration had before 2026-11-28; it sorted before create_sections_table. */
    private const OLD_NAME = '2024_03_09_123512_create_questions_table';

    public function up()
    {
        // An install that ran this file under its old name already has the table:
        // drop the stale history row and skip, so the rename never re-creates it.
        if (Schema::hasTable('questions')) {
            $history = config('database.migrations');
            DB::table(is_array($history) ? $history['table'] : $history)->where('migration', self::OLD_NAME)->delete();

            return;
        }

        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('section_id');
            $table->foreign('section_id')->references('id')->on('sections')->onDelete('cascade');
            $table->text('title');
            $table->text('text')->nullable();
            // Add columns for images if needed
            $table->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('questions');
    }
}
