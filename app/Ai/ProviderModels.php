<?php

namespace App\Ai;

use App\Ai\Testing\DemoAi;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** The model ids a provider's own list endpoint reports, read with the server key only. */
final class ProviderModels
{
    public const MAX = 500;

    /** Seconds a failed list is remembered, so page hits do not each wait on a dead provider. */
    public const FAILURE_TTL = 60;

    /** Cache::remember() never stores null, so a failure is cached as this marker. */
    private const FAILED = '__failed__';

    /** @return list<string>|null null when there is no key, the call fails, or the provider is unknown */
    public function list(string $provider): ?array
    {
        if (! array_key_exists($provider, config('ai.providers'))) {
            return null;
        }

        if (DemoAi::active()) {
            return $this->demo($provider);
        }

        if (! ProviderKeys::isSet($provider)) {
            return null;
        }

        $key = 'ai.provider-models.'.$provider;
        $cached = Cache::get($key);
        if ($cached === self::FAILED) {
            return null;
        }
        if (is_array($cached)) {
            return $cached;
        }

        $ids = $this->fetch($provider);
        $ids === null
            ? Cache::put($key, self::FAILED, self::FAILURE_TTL)
            : Cache::put($key, $ids, (int) config('ai.model_list.ttl', 600));

        return $ids;
    }

    /** @return list<string>|null */
    private function fetch(string $provider): ?array
    {
        $path = config("ai.model_list.paths.$provider");
        $base = rtrim((string) config("prism.providers.$provider.url"), '/');
        if ($path === null || $base === '') {
            return null;
        }
        $key = (string) config("prism.providers.$provider.api_key");

        try {
            $request = Http::timeout((int) config('ai.model_list.timeout', 8))->acceptJson();
            $query = [];
            switch ($provider) {
                case 'anthropic':
                    $request = $request->withHeaders(['x-api-key' => $key, 'anthropic-version' => (string) config('prism.providers.anthropic.version')]);
                    $query = ['limit' => 1000];
                    break;
                case 'gemini':
                    $request = $request->withHeaders(['x-goog-api-key' => $key]);
                    $query = ['pageSize' => 1000];
                    break;
                case 'ollama':
                    break;
                default:
                    $request = $request->withToken($key);
            }
            $response = $request->get($base.$path, $query);
            if (! $response->successful()) {
                return null;
            }
            $ids = $this->parse($provider, $response->json());
        } catch (Throwable) {
            return null;
        }

        return $ids === [] ? null : $ids;
    }

    /** @return list<string> */
    private function parse(string $provider, mixed $body): array
    {
        if (! is_array($body)) {
            return [];
        }

        $ids = [];
        if ($provider === 'ollama') {
            foreach ($body['models'] ?? [] as $m) {
                $ids[] = $m['name'] ?? null;
            }
        } elseif ($provider === 'gemini') {
            foreach ($body['models'] ?? [] as $m) {
                if (in_array('generateContent', $m['supportedGenerationMethods'] ?? [], true)) {
                    $ids[] = preg_replace('#^models/#', '', (string) ($m['name'] ?? ''));
                }
            }
        } else {
            foreach ($body['data'] ?? [] as $m) {
                $ids[] = $m['id'] ?? null;
            }
        }

        $ids = array_values(array_unique(array_filter($ids, fn ($id) => is_string($id) && strlen($id) <= 100 && preg_match(ModelCatalog::ID_REGEX, $id) === 1)));
        sort($ids, SORT_STRING);
        if ($provider === 'openrouter') {
            usort($ids, fn ($a, $b) => str_ends_with($b, ':free') <=> str_ends_with($a, ':free'));
        }

        return array_slice($ids, 0, self::MAX);
    }

    /** @return list<string> */
    private function demo(string $provider): array
    {
        $ids = [];
        foreach (DemoAi::models() as $models) {
            foreach ($models as [$p, $m]) {
                if ($p === $provider) {
                    $ids[$m] = true;
                }
            }
        }
        $ids = array_keys($ids);
        sort($ids, SORT_STRING);

        return $ids;
    }
}
