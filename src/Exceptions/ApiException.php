<?php

declare(strict_types=1);

namespace AiUtils\Exceptions;

/**
 * Generic API error for any 4xx/5xx status not covered by a more
 * specific exception type (e.g. 400, 404, 409, 422).
 */
class ApiException extends AiUtilsException
{
}
