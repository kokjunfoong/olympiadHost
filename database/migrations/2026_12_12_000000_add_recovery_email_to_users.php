<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Where password reset links go for accounts whose own address is not a real mailbox
        // (login-page team generator accounts at the test-account domain). Set only by the generator.
        Schema::table('users', function (Blueprint $table) {
            $table->string('recovery_email', 254)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('recovery_email');
        });
    }
};
