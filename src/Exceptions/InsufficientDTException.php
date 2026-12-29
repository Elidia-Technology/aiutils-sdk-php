<?php

declare(strict_types=1);

namespace AiUtils\Exceptions;

/**
 * Thrown when the developer's DT (developer token) balance is too low
 * to cover the cost of the request (HTTP 402).
 */
class InsufficientDTException extends AiUtilsException
{
}
