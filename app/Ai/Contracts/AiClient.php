<?php

namespace App\Ai\Contracts;

use App\Ai\AiResult;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Ai\ModelChoice;

interface AiClient
{
    /** True when the feature has a provider that is configured and usable. */
    public function available(string $feature): bool;

    /**
     * A choice (from the host's allowlist) is tried first; the feature's own attempts follow as fallback.
     *
     * @throws AiUnavailable when the feature has no usable provider
     * @throws AiFailed when every attempt failed
     */
    public function text(string $feature, string $system, string $prompt, ?ModelChoice $choice = null): AiResult;
}
