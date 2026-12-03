<?php

namespace App\Ai;

use App\Ai\Contracts\AiClient;
use App\Ai\Contracts\AiTransport;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Models\AiUsageLog;
use App\Models\User;
use Closure;
use Throwable;

/**
 * Resolves the feature's settings, tries the primary then the fallback once, and logs every attempt.
 * An attempt whose provider the signed-in user has their own key for runs on that key (UserKeys).
 */
final class ManagedAiClient implements AiClient
{
    public function __construct(private AiSettings $settings, private AiTransport $transport, private ?ModelAllowlist $allowlist = null, private ?ModelCatalog $catalog = null, private ?UserKeys $keys = null) {}

    public function available(string $feature): bool
    {
        if (AiAccess::denied()) {
            return false;
        }
        $vision = $this->settings->needsVision($feature);
        $attempts = $vision ? array_filter($this->settings->usableAttempts($feature), fn ($a) => $this->catalog()->isVision($a['provider'], $a['model'])) : $this->settings->usableAttempts($feature);

        return $attempts !== [] || ($this->allowlist?->for($feature)->isNotEmpty() ?? false);
    }

    public function usesOwnKey(string $feature, ?ModelChoice $choice = null): bool
    {
        $user = auth()->user();
        if (! $user instanceof User) {
            return false;
        }
        [$attempts] = $this->attempts($feature, $choice, $this->settings->needsVision($feature));

        return $attempts !== [] && $this->keys()->has($user, $attempts[0]['provider']);
    }

    public function text(string $feature, string $system, string $prompt, ?ModelChoice $choice = null): AiResult
    {
        $config = $this->settings->for($feature);

        return $this->run($feature, $choice, false, fn (array $a, ?string $key) => $this->transport->generate(
            $a['provider'], $a['model'], $system, $prompt, $config->temperature, $config->maxTokens, $key,
        ));
    }

    public function vision(string $feature, string $system, string $prompt, array $images, ?ModelChoice $choice = null): AiResult
    {
        $config = $this->settings->for($feature);

        return $this->run($feature, $choice, true, fn (array $a, ?string $key) => $this->transport->generateWithImages(
            $a['provider'], $a['model'], $system, $prompt, $images, $config->temperature, $config->maxTokens, $key,
        ));
    }

    /**
     * The attempts in order (the choice first) and the choice that survived the filters.
     *
     * @return array{0: list<array{provider:string,model:string}>, 1: ?ModelChoice}
     */
    private function attempts(string $feature, ?ModelChoice $choice, bool $vision): array
    {
        $attempts = $this->settings->usableAttempts($feature);
        if ($choice !== null && ProviderKeys::usable($choice->provider)) {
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

        return [$attempts, $choice];
    }

    /** @param Closure(array{provider:string,model:string}, ?string): AiResult $call */
    private function run(string $feature, ?ModelChoice $choice, bool $vision, Closure $call): AiResult
    {
        if (AiAccess::denied()) {
            throw AiUnavailable::accessDenied();
        }
        $user = auth()->user();
        $user = $user instanceof User ? $user : null;
        [$attempts, $choice] = $this->attempts($feature, $choice, $vision);
        if ($attempts !== [] && $this->keys()->has($user, $attempts[0]['provider'])) {
            // The limits let this call skip the shared-key caps because it runs on the user's key,
            // so it must not fall back to a server key.
            $attempts = array_values(array_filter($attempts, fn ($a) => $this->keys()->has($user, $a['provider'])));
        }
        if ($attempts === []) {
            throw AiUnavailable::noProvider($feature);
        }

        $last = null;
        $rateLimited = false;
        $rejected = null;
        $ownKeyUsed = false;

        foreach ($attempts as $index => $attempt) {
            $started = hrtime(true);
            $byUser = $choice !== null && $choice->byUser && $index === 0;
            $source = $choice !== null && $index === 0 ? $choice->source : ModelChoice::SETTINGS;
            $key = $this->keys()->key($user, $attempt['provider']);
            $ownKeyUsed = $ownKeyUsed || $key !== null;
            try {
                $result = $call($attempt, $key);
            } catch (Throwable $e) {
                $this->log($feature, $attempt, null, $started, $index > 0, $e, $byUser, $source, $key !== null);
                $last = $e;
                $rateLimited = $rateLimited || ErrorSummary::category($e) === 'rate_limited';
                if ($key !== null && ErrorSummary::category($e) === 'auth') {
                    $rejected = $attempt['provider'];
                }

                continue;
            }

            $this->log($feature, $attempt, $result, $started, $index > 0, null, $byUser, $source, $key !== null);

            return $result;
        }

        // A rejected own key is the one failure the user can fix, so it wins over the other categories.
        // Providers echo a rejected key in their error text, so a run on a user's key drops the provider
        // exception: a later report($e) or an uncaught path cannot write the key to the log.
        throw new AiFailed(
            "AI request for [$feature] failed.",
            0,
            $ownKeyUsed ? null : $last,
            $rejected !== null ? 'user_key_rejected' : ErrorSummary::category($last),
            $rejected === null && $rateLimited,
            $rejected,
        );
    }

    private function catalog(): ModelCatalog
    {
        return $this->catalog ??= new ModelCatalog;
    }

    private function keys(): UserKeys
    {
        return $this->keys ??= app(UserKeys::class);
    }

    private function log(string $feature, array $attempt, ?AiResult $result, int $started, bool $fallback, ?Throwable $error, bool $chosenByUser = false, string $source = ModelChoice::SETTINGS, bool $userKey = false): void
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
            'user_key' => $userKey,
        ]);
    }

    private function cost(string $provider, string $model, int $in, int $out): ?float
    {
        return Pricing::cost($provider, $model, $in, $out);
    }
}
