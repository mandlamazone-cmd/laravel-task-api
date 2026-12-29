<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Gives every API error the same shape: a readable message, a stable code and, for
 * validation errors, the messages per field.
 */
class ApiErrorFormatter
{
    private const array CODES = [
        400 => 'bad_request',
        401 => 'unauthenticated',
        403 => 'forbidden',
        404 => 'not_found',
        405 => 'method_not_allowed',
        409 => 'conflict',
        413 => 'payload_too_large',
        429 => 'too_many_requests',
        503 => 'unavailable',
    ];

    public function format(Response $response, Throwable $exception): Response
    {
        if (! $response instanceof JsonResponse) {
            return $response;
        }

        $code = $this->code($response->getStatusCode(), $exception);

        // A missing record and a record the user may not see must be indistinguishable,
        // so the 404 body never says which of the two it was.
        $body = $response->getStatusCode() === 404
            ? ['message' => 'Not found.', 'code' => $code]
            : [...$response->getData(true), 'code' => $code];

        return $response->setData($body);
    }

    private function code(int $status, Throwable $exception): string
    {
        return match (true) {
            $exception instanceof ValidationException => 'validation_failed',
            $exception instanceof IdempotencyKeyReused => 'idempotency_key_reused',
            default => self::CODES[$status] ?? ($status >= 500 ? 'server_error' : 'request_failed'),
        };
    }
}
