<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_feature_settings', function (Blueprint $table) {
            $table->id();
            $table->string('feature')->unique();
            $table->string('provider');
            $table->string('model');
            $table->decimal('temperature', 3, 2);
            $table->unsignedInteger('max_tokens');
            $table->string('fallback_provider')->default('none');
            $table->string('fallback_model')->default('');
            $table->timestamps();
        });

        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->string('feature')->index();
            $table->string('provider');
            $table->string('model');
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('duration_ms')->default(0);
            $table->decimal('cost', 12, 6)->nullable();
            $table->boolean('success');
            $table->boolean('is_fallback')->default(false);
            $table->string('error', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');
        Schema::dropIfExists('ai_feature_settings');
    }
};
