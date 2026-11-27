<?php

namespace App\Ai\Contracts;

use App\Ai\AiResult;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;

interface AiClient
{
    /** True when the feature has a provider that is configured and usable. */
    public function available(string $feature): bool;

    /**
     * @throws AiUnavailable when the feature has no usable provider
     * @throws AiFailed when every attempt failed
     */
    public function text(string $feature, string $system, string $prompt): AiResult;
}
