<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// A delegation is a country code plus an optional number (USA-10, USA-11),
// shown as `code`, so one country can field several test delegations.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delegations', function (Blueprint $table) {
            $table->string('country_code', 3)->nullable();
            $table->unsignedInteger('number')->nullable();
            $table->string('code')->nullable();
        });

        $taken = [];
        foreach (DB::table('delegations')->orderBy('id')->get() as $d) {
            $country = strtoupper(substr($d->tag ?: $d->name, 0, 3));
            $code = strtoupper($d->tag ?: $d->name);
            for ($n = 2; isset($taken[$code]); $n++) {
                $code = strtoupper($d->tag ?: $d->name) . '-' . $n;
            }
            $taken[$code] = true;
            DB::table('delegations')->where('id', $d->id)->update(['country_code' => $country, 'code' => $code]);
        }

        Schema::table('delegations', function (Blueprint $table) {
            $table->unique('code');
        });
    }

    public function down(): void
    {
        Schema::table('delegations', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn(['country_code', 'number', 'code']);
        });
    }
};
