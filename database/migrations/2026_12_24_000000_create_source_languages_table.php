<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('source_languages', function (Blueprint $table) {
            $table->id();
            $table->string('language');
            $table->timestamps();
        });

        // Plain insert on purpose: an old migration must not depend on app classes that may change later.
        $configured = config('olym.source_language', 'English');
        $configured = is_string($configured) ? trim($configured) : '';
        DB::table('source_languages')->insert([
            'language' => $configured !== '' ? $configured : 'English',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('source_languages');
    }
};
