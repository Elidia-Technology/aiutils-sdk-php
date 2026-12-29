<?php

declare(strict_types=1);

namespace AiUtils\Internal;

use AiUtils\Exceptions\AiUtilsException;
use AiUtils\Exceptions\ApiException;
use AiUtils\Exceptions\AuthenticationException;
use AiUtils\Exceptions\ForbiddenException;
use AiUtils\Exceptions\InsufficientDTException;
use AiUtils\Exceptions\ProviderException;
use AiUtils\Exceptions\RateLimitException;

/**
 * Maps HTTP status codes and response bodies to the SDK's typed
 * exception hierarchy. Internal use only.
 *
 * @internal
 */
final class ErrorClassifier
{
    private function __construct()
    {
    }

    /**
     * Builds the appropriate typed exception for the given HTTP status code.
     */
    public static function classify(int $statusCode, string $message, ?string $retryAfter = null): AiUtilsException
    {
        return match (true) {
            $statusCode === 401 => new AuthenticationException($message, 401),
            $statusCode === 402 => new InsufficientDTException($message, 402),
            $statusCode === 403 => new ForbiddenException($message, 403),
            $statusCode === 429 => new RateLimitException($message, 429, $retryAfter),
            $statusCode === 502 || $statusCode === 503 => new ProviderException($message, $statusCode),
            default => new ApiException($message, $statusCode),
        };
    }

    /**
     * Extracts a human-readable error message from a JSON (or plain
     * text) error response body. Looks for `error.message`, then
     * `detail`, falling back to a truncated raw body.
     */
    public static function extractErrorDetail(string $body): string
    {
        $decoded = json_decode($body, true);

        if (is_array($decoded)) {
            $errorMessage = $decoded['error']['message'] ?? null;
            if (is_string($errorMessage) && $errorMessage !== '') {
                return $errorMessage;
            }

            $detail = $decoded['detail'] ?? null;
            if (is_string($detail) && $detail !== '') {
                return $detail;
            }
        }

        $s = $body;
        if (strlen($s) > 500) {
            $s = substr($s, 0, 500);
        }

        return $s === '' ? 'unknown error' : $s;
    }
}
