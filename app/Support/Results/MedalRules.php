<?php

namespace App\Support\Results;

use Illuminate\Support\Facades\DB;

/**
 * Optional medal cut-offs, stored as one setting. Each tier is a share of the
 * ranked students (default gold 8%, silver 17%, bronze 25%); the cut-offs are
 * cumulative (8, 25, 50 percent). A student gets the best medal whose cut-off
 * count is at least their rank, so ties never split across a boundary.
 * Honourable mention: no medal but full marks on at least one question that
 * has a known maximum.
 */
final class MedalRules
{
    public const KEY = 'medals';

    public const DEFAULTS = ['enabled' => false, 'gold' => 8.0, 'silver' => 17.0, 'bronze' => 25.0, 'honourable_mention' => true];

    public static function get(): array
    {
        $raw = DB::table('tournament_settings')->where('key', self::KEY)->value('value');
        $stored = is_string($raw) ? (json_decode($raw, true) ?: []) : [];

        $rules = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        foreach (['gold', 'silver', 'bronze'] as $tier) {
            $rules[$tier] = (float) $rules[$tier];
        }

        return $rules;
    }

    public static function save(array $rules): void
    {
        $now = now();
        DB::table('tournament_settings')->updateOrInsert(['key' => self::KEY], [
            'value' => json_encode(array_intersect_key($rules, self::DEFAULTS)), 'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** @return array{gold:int,silver:int,bronze:int} cumulative number of ranks that earn each medal */
    public static function cutoffs(array $rules, int $ranked): array
    {
        $gold = $rules['gold'];
        $silver = $gold + $rules['silver'];
        $bronze = $silver + $rules['bronze'];
        $count = fn (float $pct) => (int) floor($ranked * $pct / 100 + 0.5);

        return ['gold' => $count($gold), 'silver' => $count($silver), 'bronze' => $count($bronze)];
    }

    public static function medalFor(int $rank, array $cutoffs): ?string
    {
        foreach (['gold', 'silver', 'bronze'] as $medal) {
            if ($rank <= $cutoffs[$medal]) {
                return $medal;
            }
        }

        return null;
    }
}
