<?php

namespace App\Ai\Exceptions;

use App\Ai\AiAccess;
use Throwable;

class AiUnavailable extends AiException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        public readonly bool $noProvider = false,
        public readonly bool $accessDenied = false,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public static function noProvider(string $feature): self
    {
        return new self('No usable AI provider for ['.$feature.'].', 0, null, true);
    }

    public static function accessDenied(): self
    {
        return new self(AiAccess::refusal(), 0, null, false, true);
    }
}
