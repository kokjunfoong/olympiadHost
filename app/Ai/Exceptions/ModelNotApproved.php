<?php

namespace App\Ai\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** A submitted model is not on the feature's allowlist; stays a 422 unless the caller catches it. */
final class ModelNotApproved extends HttpException
{
    public const MESSAGE = 'That model is not approved for this feature. Please pick one from the list.';

    public function __construct()
    {
        parent::__construct(422, self::MESSAGE);
    }
}
