<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_ai_defaults', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('feature');
            $table->string('provider');
            $table->string('model');
            $table->timestamps();
            $table->unique(['user_id', 'feature']);
        });

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->string('source', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropColumn('source');
        });
        Schema::dropIfExists('user_ai_defaults');
    }
};
