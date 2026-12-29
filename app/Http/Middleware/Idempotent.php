<?php

namespace App\Http\Middleware;

use App\Exceptions\IdempotencyKeyReused;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Throwable;

/**
 * Lets a client repeat a create safely. A phone that loses its connection cannot know
 * whether the first attempt arrived; with the same Idempotency-Key it gets the first
 * answer back instead of a second record.
 *
 * The key is written in the same transaction as the record. The two are saved together
 * or not at all, and a second request with the same key waits on the unique index until
 * the first has finished.
 */
class Idempotent
{
    public const string HEADER = 'Idempotency-Key';

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if ($key === null) {
            return $next($request);
        }

        if ($key === '' || strlen($key) > 255) {
            throw ValidationException::withMessages([self::HEADER => 'The Idempotency-Key must be 1 to 255 characters long.']);
        }

        $fingerprint = hash('sha256', $request->method().' '.$request->path().' '.$request->getContent());

        return $this->replay($request, $key, $fingerprint) ?? $this->run($request, $next, $key, $fingerprint);
    }

    private function run(Request $request, Closure $next, string $key, string $fingerprint): Response
    {
        DB::beginTransaction();

        try {
            $record = IdempotencyKey::create([
                'user_id' => $request->user()->id,
                'key' => $key,
                'fingerprint' => $fingerprint,
            ]);
        } catch (UniqueConstraintViolationException) {
            DB::rollBack();

            // The first request committed while this one was waiting. If it was rolled back
            // instead, there is nothing to replay and the client may try again.
            return $this->replay($request, $key, $fingerprint)
                ?? throw new ConflictHttpException('The first request with this Idempotency-Key did not finish. Try again.');
        }

        try {
            $response = $next($request);
        } catch (Throwable $exception) {
            DB::rollBack();

            throw $exception;
        }

        // A refused request leaves no trace, so it can be corrected and sent again with the same key.
        if (! $response->isSuccessful()) {
            DB::rollBack();

            return $response;
        }

        $record->update(['status' => $response->getStatusCode(), 'body' => $response->getContent()]);
        DB::commit();

        return $response;
    }

    private function replay(Request $request, string $key, string $fingerprint): ?Response
    {
        $record = IdempotencyKey::where('user_id', $request->user()->id)->where('key', $key)->first();

        if ($record === null) {
            return null;
        }

        if (! hash_equals($record->fingerprint, $fingerprint)) {
            throw new IdempotencyKeyReused;
        }

        return response($record->body, $record->status, [
            'Content-Type' => 'application/json',
            'Idempotency-Replayed' => 'true',
        ]);
    }
}
