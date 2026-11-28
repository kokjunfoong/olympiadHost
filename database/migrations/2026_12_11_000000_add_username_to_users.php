<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->after('name');
        });

        // Every existing account gets its email's local part, slugged to [a-z0-9._-] and
        // de-duplicated with -2, -3, ... in id order. The slugging is copied from
        // App\Support\Username on purpose: a migration must not change when that class does.
        $used = [];
        DB::table('users')->orderBy('id')->select(['id', 'email'])->each(function ($user) use (&$used) {
            $base = $this->slug(Str::before((string) $user->email, '@'));
            for ($candidate = $base, $n = 2; isset($used[$candidate]); $n++) {
                $candidate = $base.'-'.$n;
            }
            $used[$candidate] = true;
            DB::table('users')->where('id', $user->id)->update(['username' => $candidate]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unique('username');
        });
    }

    public function down(): void
    {
        // Index first: SQLite cannot drop a column an index still uses.
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('username');
        });
    }

    private function slug(string $value): string
    {
        $slug = preg_replace('/[^a-z0-9._-]+/', '-', Str::lower(Str::ascii($value))) ?? '';
        $slug = rtrim(substr(ltrim($slug, '._-'), 0, 46), '._-');

        return strlen($slug) >= 3 ? $slug : str_pad($slug === '' ? 'user' : $slug.'-user', 3, '0');
    }
};
