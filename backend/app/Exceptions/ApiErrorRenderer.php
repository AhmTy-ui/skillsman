<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every API error in the standard envelope: {code, message, field_errors?, request_id}.
 * Internal details (stack traces, SQL, class names) are never exposed outside debug mode.
 */
class ApiErrorRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$status, $code, $message, $fields] = match (true) {
            $e instanceof ApiException => [$e->status, $e->errorCode, $e->getMessage(), null],
            $e instanceof ValidationException => [422, 'validation_failed', 'Some fields need attention.', $e->errors()],
            $e instanceof AuthenticationException => [401, 'unauthenticated', 'Sign in to continue.', null],
            $e instanceof TokenMismatchException => [419, 'csrf_mismatch', 'Your session expired. Refresh the page and try again.', null],
            $e instanceof HttpExceptionInterface => $this->http($e),
            default => [500, 'server_error', 'Something went wrong. Try again later.', null],
        };

        if ($status === 500 && config('app.debug')) {
            $message = $e->getMessage();
        }

        $body = ['code' => $code, 'message' => $message];
        if ($fields) {
            $body['field_errors'] = $fields;
        }
        $body['request_id'] = $request->attributes->get('request_id');

        $response = new JsonResponse($body, $status);

        if ($e instanceof HttpExceptionInterface) {
            $response->headers->add(array_intersect_key($e->getHeaders(), array_flip(['Retry-After', 'X-RateLimit-Limit', 'X-RateLimit-Remaining'])));
        }

        return $response;
    }

    /** @return array{int, string, string, null} */
    private function http(HttpExceptionInterface $e): array
    {
        $status = $e->getStatusCode();

        return match ($status) {
            403 => [403, 'forbidden', 'You do not have access to this.', null],
            404 => [404, 'not_found', 'Not found.', null],
            405 => [405, 'method_not_allowed', 'Method not allowed.', null],
            419 => [419, 'csrf_mismatch', 'Your session expired. Refresh the page and try again.', null],
            429 => [429, 'too_many_requests', 'Too many attempts. Wait a moment and try again.', null],
            503 => [503, 'unavailable', 'Skillsman is temporarily unavailable.', null],
            default => [$status, 'http_error', 'The request could not be completed.', null],
        };
    }
}
