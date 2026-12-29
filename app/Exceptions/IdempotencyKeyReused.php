<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class IdempotencyKeyReused extends HttpException
{
    public function __construct()
    {
        parent::__construct(422, 'This Idempotency-Key was already used for a different request.');
    }
}
