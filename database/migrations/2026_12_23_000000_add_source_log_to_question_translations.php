<?php

use App\Models\QuestionTranslation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('question_translations', function (Blueprint $table) {
            $table->foreignId('source_log_id')->nullable()->after('title')->constrained('questions_logs')->nullOnDelete();
        });

        // Rows written before this column existed were checked against whatever English is current now.
        QuestionTranslation::backfillSourceLogIds();
    }

    public function down(): void
    {
        Schema::table('question_translations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('source_log_id');
        });
    }
};
