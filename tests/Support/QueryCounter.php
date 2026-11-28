<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

final class QueryCounter
{
    /** @return array{0: mixed, 1: int} */
    public static function count(callable $work): array
    {
        $n = 0;
        DB::listen(function () use (&$n) {
            $n++;
        });
        $result = $work();

        return [$result, $n];
    }
}
