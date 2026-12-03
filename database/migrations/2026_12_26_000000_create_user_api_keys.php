<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_api_keys', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 32);
            // Encrypted with the app key (model cast); text because the ciphertext is far longer than the key.
            $table->text('api_key');
            $table->string('last_four', 4);
            $table->timestamps();
            $table->unique(['user_id', 'provider']);
        });

        Schema::table('ai_usage_logs', function (Blueprint $table) {
            // Calls made with the user's own key; the per-user and global caps leave them out.
            $table->boolean('user_key')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('ai_usage_logs', function (Blueprint $table) {
            $table->dropColumn('user_key');
        });
        Schema::dropIfExists('user_api_keys');
    }
};
