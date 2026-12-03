<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_translations', function (Blueprint $table) {
            // updated_at is whole seconds, so two saves in one second still match a timestamp token.
            $table->unsignedInteger('save_version')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('question_translations', function (Blueprint $table) {
            $table->dropColumn('save_version');
        });
    }
};
