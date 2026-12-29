<?php

declare(strict_types=1);

namespace AiUtils\Exceptions;

/**
 * Base exception for all AiUtils SDK errors.
 *
 * Every error raised by the SDK (transport failures, non-2xx API
 * responses, malformed responses) extends this class, so callers can
 * catch \AiUtils\Exceptions\AiUtilsException to handle any SDK error
 * generically, or catch one of the specific subclasses for targeted
 * handling.
 */
class AiUtilsException extends \RuntimeException
{
    private readonly string $rawMessage;
    private readonly int $statusCode;

    public function __construct(string $message, int $statusCode = 0, ?\Throwable $previous = null)
    {
        $this->rawMessage = $message;
        $this->statusCode = $statusCode;

        $formatted = $statusCode > 0
            ? sprintf('aiutils: %s (HTTP %d)', $message, $statusCode)
            : sprintf('aiutils: %s', $message);

        parent::__construct($formatted, $statusCode, $previous);
    }

    /**
     * The HTTP status code that produced this error, or 0 if the error
     * was not associated with an HTTP response (e.g. a network failure).
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * The original, unformatted error message (without the "aiutils:"
     * prefix or the "(HTTP nnn)" suffix).
     */
    public function getRawMessage(): string
    {
        return $this->rawMessage;
    }
}
