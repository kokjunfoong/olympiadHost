<?php

namespace App\Ai\Exceptions;

use App\Ai\ErrorSummary;
use Throwable;

class AiFailed extends AiException
{
    public function __construct(
        string $message = '',
        int $code = 0,
        ?Throwable $previous = null,
        private readonly ?string $failureCategory = null,
        public readonly bool $rateLimited = false,
        // Set when the user's own key for this provider was refused (category user_key_rejected).
        public readonly ?string $provider = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    /** The last attempt's category, unless any attempt was rate limited. */
    public function category(): string
    {
        if ($this->rateLimited) {
            return 'rate_limited';
        }
        if ($this->failureCategory !== null) {
            return $this->failureCategory;
        }
        $previous = $this->getPrevious();

        return $previous !== null ? ErrorSummary::category($previous) : 'error';
    }
}
