<?php

namespace App\Support\Translation;

use App\Models\UiTranslation;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

/** Wraps the file loader and lays the host's database overrides over each locale's group file. */
class DbOverrideLoader implements Loader
{
    public function __construct(private Loader $files) {}

    public static function cacheKey(string $locale, string $group): string
    {
        return "ui-translations.$locale.$group";
    }

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);

        if ($group === '*' || ($namespace !== null && $namespace !== '*')) {
            return $lines;
        }

        foreach (self::overrides($locale, $group) as $key => $value) {
            Arr::set($lines, $key, $value);
        }

        return $lines;
    }

    /** @return array<string,string> item key (without the group) => value */
    public static function overrides(string $locale, string $group): array
    {
        return Cache::rememberForever(self::cacheKey($locale, $group), function () use ($locale, $group) {
            try {
                return UiTranslation::query()->where('locale', $locale)->where('key', 'like', "$group.%")->pluck('value', 'key')
                    ->mapWithKeys(fn ($v, $k) => [substr($k, strlen($group) + 1) => $v])->all();
            } catch (\Throwable) {
                return [];
            }
        });
    }

    public static function forget(string $locale, string $key): void
    {
        Cache::forget(self::cacheKey($locale, explode('.', $key, 2)[0]));
        app('translator')->setLoaded([]);
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }
}
