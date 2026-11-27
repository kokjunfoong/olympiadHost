<?php

namespace App\Ai;

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Models\AiCustomModel;
use App\Models\AiUsageLog;
use Closure;
use Throwable;

/** Resolves the feature's settings, tries the primary then the fallback once, and logs every attempt. */
final class ManagedAiClient implements AiClient
{
    public function __construct(private AiSettings $settings, private AiTransport $transport, private ?ModelAllowlist $allowlist = null, private ?ModelCatalog $catalog = null) {}

    public function available(string $feature): bool
    {
        $vision = $this->settings->needsVision($feature);
        $attempts = $vision ? array_filter($this->settings->usableAttempts($feature), fn ($a) => $this->catalog()->isVision($a['provider'], $a['model'])) : $this->settings->usableAttempts($feature);

        return $attempts !== [] || ($this->allowlist?->for($feature)->isNotEmpty() ?? false);
    }

    public function text(string $feature, string $system, string $prompt, ?ModelChoice $choice = null): AiResult
    {
        $config = $this->settings->for($feature);

        return $this->run($feature, $choice, false, fn (array $a) => $this->transport->generate(
            $a['provider'], $a['model'], $system, $prompt, $config->temperature, $config->maxTokens,
        ));
    }

    public function vision(string $feature, string $system, string $prompt, array $images, ?ModelChoice $choice = null): AiResult
    {
        $config = $this->settings->for($feature);

        return $this->run($feature, $choice, true, fn (array $a) => $this->transport->generateWithImages(
            $a['provider'], $a['model'], $system, $prompt, $images, $config->temperature, $config->maxTokens,
        ));
    }

    private function run(string $feature, ?ModelChoice $choice, bool $vision, Closure $call): AiResult
    {
        $attempts = $this->settings->usableAttempts($feature);
        if ($choice !== null && ProviderKeys::isSet($choice->provider)) {
            $attempts = [$choice->attempt(), ...array_values(array_filter($attempts, fn ($a) => $a !== $choice->attempt()))];
        } else {
            $choice = null;
        }
        if ($vision) {
            // A text-only model would get the prompt without the sheet and invent an answer.
            $attempts = array_values(array_filter($attempts, fn ($a) => $this->catalog()->isVision($a['provider'], $a['model'])));
            if ($choice !== null && ($attempts[0] ?? null) !== $choice->attempt()) {
                $choice = null;
            }
        }
        if ($attempts === []) {
            throw new AiUnavailable("No usable AI provider for [$feature].");
        }

        $last = null;

        foreach ($attempts as $index => $attempt) {
            $started = hrtime(true);
            $byUser = $choice !== null && $choice->byUser && $index === 0;
            try {
                $result = $call($attempt);
            } catch (Throwable $e) {
                $this->log($feature, $attempt, null, $started, $index > 0, $e, $byUser);
                $last = $e;

                continue;
            }

            $this->log($feature, $attempt, $result, $started, $index > 0, null, $byUser);

            return $result;
        }

        throw new AiFailed("AI request for [$feature] failed.", 0, $last);
    }

    private function catalog(): ModelCatalog
    {
        return $this->catalog ??= new ModelCatalog;
    }

    private function log(string $feature, array $attempt, ?AiResult $result, int $started, bool $fallback, ?Throwable $error, bool $chosenByUser = false): void
    {
        $in = $result->inputTokens ?? 0;
        $out = $result->outputTokens ?? 0;

        AiUsageLog::create([
            'feature' => $feature,
            'provider' => $attempt['provider'],
            'model' => $attempt['model'],
            'input_tokens' => $in,
            'output_tokens' => $out,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
            'cost' => $result ? $this->cost($attempt['provider'], $attempt['model'], $in, $out) : null,
            'success' => $result !== null,
            'is_fallback' => $fallback,
            'error' => $error ? ErrorSummary::of($error) : null,
            'chosen_by_user' => $chosenByUser,
            'user_id' => auth()->id(),
        ]);
    }

    private function cost(string $provider, string $model, int $in, int $out): ?float
    {
        $price = config("ai.prices.$provider.$model");
        if (! $price && ($c = AiCustomModel::where(['provider' => $provider, 'model' => $model])->first()) && $c->input_price !== null && $c->output_price !== null) {
            $price = [$c->input_price, $c->output_price];
        }

        return $price ? ($in * $price[0] + $out * $price[1]) / 1_000_000 : null;
    }
}
