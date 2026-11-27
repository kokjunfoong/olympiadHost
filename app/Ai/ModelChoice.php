<?php

namespace App\Ai;

/** A provider and model picked for one call; byUser marks a pick made by a person, not the default. */
final class ModelChoice
{
    public function __construct(
        public readonly string $provider,
        public readonly string $model,
        public readonly bool $byUser = true,
    ) {}

    public function key(): string
    {
        return $this->provider.'|'.$this->model;
    }

    /** @return array{provider:string,model:string} */
    public function attempt(): array
    {
        return ['provider' => $this->provider, 'model' => $this->model];
    }
}
