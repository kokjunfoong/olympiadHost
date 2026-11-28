<?php

use App\Support\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// A student's simple profile: age, school and country beside the name; old rows keep a null in each.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('name')->nullable()->change();
            $table->unsignedTinyInteger('age')->nullable()->after('name');
            $table->string('school', 120)->nullable()->after('age');
            $table->string('country', 3)->nullable()->after('school');
        });
        Permissions::install();
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['age', 'school', 'country']);
        });
    }
};
