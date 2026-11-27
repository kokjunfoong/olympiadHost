<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Accounts made by the login-page team generator: no AI features (they cost money).
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('ai_disabled')->default(false);
        });
        // A keyed hash of the guest's IP, never the IP itself; drives the per-IP daily limit.
        // expires_at becomes nullable: generated teams never expire.
        Schema::table('test_account_requests', function (Blueprint $table) {
            $table->string('ip_hash', 64)->nullable()->index();
            $table->timestamp('expires_at')->nullable()->change();
        });
    }

    public function down(): void
    {
        // The column is NOT NULL again below; a never-expiring row gets its creation time.
        DB::table('test_account_requests')->whereNull('expires_at')->update(['expires_at' => DB::raw('created_at')]);
        // Index first: SQLite cannot drop a column an index still uses.
        Schema::table('test_account_requests', function (Blueprint $table) {
            $table->dropIndex(['ip_hash']);
            $table->dropColumn('ip_hash');
        });
        Schema::table('test_account_requests', function (Blueprint $table) {
            $table->timestamp('expires_at')->nullable(false)->change();
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('ai_disabled');
        });
    }
};
