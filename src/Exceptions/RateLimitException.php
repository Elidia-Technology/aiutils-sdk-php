<?php

declare(strict_types=1);

namespace AiUtils\Exceptions;

/**
 * Thrown when the caller has exceeded a rate limit (HTTP 429).
 *
 * The SDK automatically retries requests that fail with a 429 up to
 * the configured max-retries limit, honoring the `Retry-After` header
 * when present. This exception is only surfaced once retries are
 * exhausted.
 */
class RateLimitException extends AiUtilsException
{
    private readonly ?string $retryAfter;

    public function __construct(string $message, int $statusCode = 429, ?string $retryAfter = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, $statusCode, $previous);
        $this->retryAfter = $retryAfter;
    }

    /**
     * The value of the `Retry-After` response header, if the server sent one.
     */
    public function getRetryAfter(): ?string
    {
        return $this->retryAfter;
    }
}
