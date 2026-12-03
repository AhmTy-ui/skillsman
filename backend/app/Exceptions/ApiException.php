<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Domain error rendered in the standard API envelope: {code, message, request_id}.
 */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
    ) {
        parent::__construct($message);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self($code, $message, 409);
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self($code, $message, 403);
    }

    public static function unprocessable(string $code, string $message): self
    {
        return new self($code, $message, 422);
    }
}
