<?php

declare(strict_types=1);

namespace AiUtils\Exceptions;

/**
 * Thrown when the upstream AI provider (OpenAI, Anthropic, Stability,
 * etc.) returned an error or is temporarily unavailable (HTTP 502/503).
 */
class ProviderException extends AiUtilsException
{
}
