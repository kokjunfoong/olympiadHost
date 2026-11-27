<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_feature_models', function (Blueprint $table) {
            $table->id();
            $table->string('feature');
            $table->string('provider');
            $table->string('model');
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['feature', 'provider', 'model']);
        });

        Schema::create('ai_custom_models', function (Blueprint $table) {
            $table->id();
            $table->string('provider');
            $table->string('model');
            $table->decimal('input_price', 10, 4)->nullable();
            $table->decimal('output_price', 10, 4)->nullable();
            $table->timestamps();
            $table->unique(['provider', 'model']);
        });

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->boolean('chosen_by_user')->default(false)->index();
        });
    }

    public function down(): void
    {
        // Index first: SQLite cannot drop a column an index still uses.
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropIndex(['chosen_by_user']);
            $table->dropColumn('chosen_by_user');
        });
        Schema::dropIfExists('ai_custom_models');
        Schema::dropIfExists('ai_feature_models');
    }
};
