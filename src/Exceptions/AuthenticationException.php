<?php

declare(strict_types=1);

namespace AiUtils\Exceptions;

/**
 * Thrown when the API key is missing, invalid, or expired (HTTP 401).
 */
class AuthenticationException extends AiUtilsException
{
}
