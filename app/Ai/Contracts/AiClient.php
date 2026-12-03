<?php

namespace App\Ai\Contracts;

use App\Ai\AiImage;
use App\Ai\AiResult;
use App\Ai\Exceptions\AiFailed;
use App\Ai\Exceptions\AiUnavailable;
use App\Ai\ModelChoice;

interface AiClient
{
    /** True when the feature has a provider that is configured and usable. */
    public function available(string $feature): bool;

    /**
     * True when the call text()/vision() would make for this choice runs on the signed-in user's own
     * provider key (UserKeys); such a call skips the shared-key caps.
     */
    public function usesOwnKey(string $feature, ?ModelChoice $choice = null): bool;

    /**
     * A choice (from the host's allowlist) is tried first; the feature's own attempts follow as fallback.
     *
     * @throws AiUnavailable when the feature has no usable provider
     * @throws AiFailed when every attempt failed
     */
    public function text(string $feature, string $system, string $prompt, ?ModelChoice $choice = null): AiResult;

    /**
     * Like text(), with images attached to the user message. Only vision-capable models are tried.
     *
     * @param  list<AiImage>  $images
     *
     * @throws AiUnavailable when the feature has no usable vision model
     * @throws AiFailed when every attempt failed
     */
    public function vision(string $feature, string $system, string $prompt, array $images, ?ModelChoice $choice = null): AiResult;
}
