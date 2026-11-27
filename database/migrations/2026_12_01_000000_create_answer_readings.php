<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->decimal('max_marks', 6, 2)->nullable();
        });

        Schema::table('ai_custom_models', function (Blueprint $table) {
            $table->boolean('vision')->default(false);
        });

        Schema::create('answer_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider')->nullable();
            $table->string('model')->nullable();
            $table->string('status');
            $table->longText('raw')->nullable();
            $table->json('parsed')->nullable();
            $table->string('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('answer_readings');
        Schema::table('ai_custom_models', fn (Blueprint $table) => $table->dropColumn('vision'));
        Schema::table('questions', fn (Blueprint $table) => $table->dropColumn('max_marks'));
    }
};
