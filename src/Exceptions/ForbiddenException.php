<?php

declare(strict_types=1);

namespace AiUtils\Exceptions;

/**
 * Thrown when a request violates a scope, permission, or IP
 * allow-list restriction (HTTP 403).
 */
class ForbiddenException extends AiUtilsException
{
}
