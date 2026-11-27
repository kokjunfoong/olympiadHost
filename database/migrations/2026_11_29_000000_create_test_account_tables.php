<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->index();
        });
        Schema::table('delegations', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable()->index();
        });

        // Survives restarts, so rate limits hold; never holds passwords.
        Schema::create('test_account_requests', function (Blueprint $table) {
            $table->id();
            $table->string('requester')->nullable()->index();
            $table->string('country', 3);
            $table->json('permissions');
            $table->string('delegation_code');
            $table->json('user_ids');
            $table->timestamp('expires_at');
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('test_account_requests');
        Schema::table('delegations', fn (Blueprint $table) => $table->dropColumn('expires_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('expires_at'));
    }
};
