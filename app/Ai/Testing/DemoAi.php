<?php

namespace App\Ai\Testing;

use App\Models\AiFeatureModel;
use App\Models\AiFeatureSetting;

/**
 * The offline demo mode: AI_FAKE_TRANSPORT=true answers every provider call with canned text
 * (DemoTransport), and seed() gives every feature settings and approved models to run on.
 */
final class DemoAi
{
    /** Only ever on in local development and in tests, whatever the env file says. */
    public static function active(): bool
    {
        return (bool) config('ai.fake_transport') && app()->environment(['local', 'testing']);
    }

    /** @return array<string,list<array{0:string,1:string}>> feature => [provider, model] list, default first */
    public static function models(): array
    {
        $text = [['openai', 'gpt-4o-mini'], ['anthropic', 'claude-haiku-4-5'], ['gemini', 'gemini-2.5-flash']];

        return [
            'translation' => $text,
            'critique' => $text,
            'comment_grouping' => $text,
            'help_chat' => $text,
            'answer_reading' => [['openai', 'gpt-4o'], ['anthropic', 'claude-sonnet-4-5'], ['gemini', 'gemini-2.5-pro']],
        ];
    }

    /** Idempotent: sets each feature to its first demo model and approves all of them. */
    public static function seed(): void
    {
        foreach (self::models() as $feature => $models) {
            [$provider, $model] = $models[0];
            AiFeatureSetting::updateOrCreate(['feature' => $feature], [
                'provider' => $provider,
                'model' => $model,
                'temperature' => config("ai.features.$feature.temperature"),
                'max_tokens' => config("ai.features.$feature.max_tokens"),
                'fallback_provider' => 'none',
                'fallback_model' => '',
            ]);
            AiFeatureModel::where('feature', $feature)->delete();
            foreach ($models as $i => [$p, $m]) {
                AiFeatureModel::create(['feature' => $feature, 'provider' => $p, 'model' => $m, 'is_default' => $i === 0]);
            }
        }
    }
}
