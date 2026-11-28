<?php

namespace App\Ai;

use App\Models\AiCustomModel;

/** What a call costs in USD from the configured or host-entered price per million tokens; null when unpriced. */
final class Pricing
{
    public static function cost(string $provider, string $model, int $in, int $out): ?float
    {
        // config() splits on dots, and model ids contain dots, so the price is read off the provider array.
        $listed = config('ai.prices.'.$provider);
        $price = is_array($listed) ? ($listed[$model] ?? null) : null;
        if (! $price && ($c = AiCustomModel::where(['provider' => $provider, 'model' => $model])->first()) && $c->input_price !== null && $c->output_price !== null) {
            $price = [$c->input_price, $c->output_price];
        }

        return $price ? ($in * $price[0] + $out * $price[1]) / 1_000_000 : null;
    }
}
