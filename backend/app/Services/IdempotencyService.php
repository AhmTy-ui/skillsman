<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\IdempotencyKey;
use App\Models\User;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Makes a mutating operation safe to retry. A repeated request with the same
 * Idempotency-Key replays the stored response instead of running the operation again.
 */
class IdempotencyService
{
    public function run(Request $request, User $user, string $operation, Closure $callback): JsonResponse
    {
        $key = (string) $request->header('Idempotency-Key', '');

        if (! preg_match('/^[A-Za-z0-9_\-]{8,100}$/', $key)) {
            throw ApiException::unprocessable('idempotency_key_required', 'An Idempotency-Key header (8-100 letters, digits, dashes) is required.');
        }

        $hash = hash('sha256', $request->path().'|'.json_encode($request->all()));

        $existing = $this->find($user, $key, $operation);

        if ($existing) {
            return $this->replay($existing, $hash);
        }

        try {
            $record = IdempotencyKey::forceCreate([
                'user_id' => $user->id,
                'key' => $key,
                'operation' => $operation,
                'request_hash' => $hash,
                'expires_at' => now()->addDay(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request with the same key won the race.
            return $this->replay($this->find($user, $key, $operation), $hash);
        }

        try {
            /** @var JsonResponse $response */
            $response = $callback();
        } catch (\Throwable $e) {
            // Failed attempts must not poison the key; the client may retry.
            $record->delete();
            throw $e;
        }

        $record->forceFill([
            'response_status' => $response->getStatusCode(),
            'response_body' => $response->getData(true),
        ])->save();

        return $response;
    }

    private function find(User $user, string $key, string $operation): ?IdempotencyKey
    {
        return IdempotencyKey::where('user_id', $user->id)
            ->where('key', $key)
            ->where('operation', $operation)
            ->first();
    }

    private function replay(?IdempotencyKey $record, string $hash): JsonResponse
    {
        if (! $record || $record->request_hash !== $hash) {
            throw ApiException::unprocessable('idempotency_key_reused', 'This Idempotency-Key was already used for a different request.');
        }

        if ($record->response_status === null) {
            throw ApiException::conflict('request_in_progress', 'An identical request is still being processed. Retry shortly.');
        }

        return response()->json($record->response_body, $record->response_status)
            ->header('Idempotent-Replayed', 'true');
    }
}
