<?php

namespace App\Ai;

/** A provider and model picked for one call; byUser marks a pick made by a person, not a default. */
final class ModelChoice
{
    public const PICK = 'pick';

    public const USER = 'user_default';

    public const GLOBAL = 'global_default';

    public const SETTINGS = 'settings';

    public function __construct(
        public readonly string $provider,
        public readonly string $model,
        public readonly bool $byUser = true,
        public readonly string $source = self::PICK,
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
