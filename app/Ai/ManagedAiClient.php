<?php

namespace App\Ai;

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Models\AiUsageLog;
use Closure;
use Throwable;

/** Resolves the feature's settings, tries the primary then the fallback once, and logs every attempt. */
final class ManagedAiClient implements AiClient
{
    public function __construct(private AiSettings $settings, private AiTransport $transport, private ?ModelAllowlist $allowlist = null, private ?ModelCatalog $catalog = null) {}

    public function available(string $feature): bool
    {
        if (AiAccess::denied()) {
            return false;
        }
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
        if (AiAccess::denied()) {
            throw AiUnavailable::accessDenied();
        }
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
            throw AiUnavailable::noProvider($feature);
        }

        $last = null;
        $rateLimited = false;

        foreach ($attempts as $index => $attempt) {
            $started = hrtime(true);
            $byUser = $choice !== null && $choice->byUser && $index === 0;
            $source = $choice !== null && $index === 0 ? $choice->source : ModelChoice::SETTINGS;
            try {
                $result = $call($attempt);
            } catch (Throwable $e) {
                $this->log($feature, $attempt, null, $started, $index > 0, $e, $byUser, $source);
                $last = $e;
                $rateLimited = $rateLimited || ErrorSummary::category($e) === 'rate_limited';

                continue;
            }

            $this->log($feature, $attempt, $result, $started, $index > 0, null, $byUser, $source);

            return $result;
        }

        throw new AiFailed(
            "AI request for [$feature] failed.",
            0,
            $last,
            ErrorSummary::category($last),
            $rateLimited,
        );
    }

    private function catalog(): ModelCatalog
    {
        return $this->catalog ??= new ModelCatalog;
    }

    private function log(string $feature, array $attempt, ?AiResult $result, int $started, bool $fallback, ?Throwable $error, bool $chosenByUser = false, string $source = ModelChoice::SETTINGS): void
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
            'source' => $source,
            'user_id' => auth()->id(),
        ]);
    }

    private function cost(string $provider, string $model, int $in, int $out): ?float
    {
        return Pricing::cost($provider, $model, $in, $out);
    }
}
