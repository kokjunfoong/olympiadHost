<?php

namespace App\Ai;

final class FeatureSettings
{
    public function __construct(
        public readonly string $feature,
        public readonly string $provider,
        public readonly string $model,
        public readonly float $temperature,
        public readonly int $maxTokens,
        public readonly string $fallbackProvider,
        public readonly string $fallbackModel,
        public readonly bool $overridden,
    ) {}

    /** @return list<array{provider:string,model:string}> */
    public function attempts(): array
    {
        $attempts = [['provider' => $this->provider, 'model' => $this->model]];
        if ($this->fallbackProvider !== 'none' && $this->fallbackModel !== '') {
            $attempts[] = ['provider' => $this->fallbackProvider, 'model' => $this->fallbackModel];
        }

        return $attempts;
    }
}
