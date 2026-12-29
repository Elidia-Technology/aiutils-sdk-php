<?php

declare(strict_types=1);

namespace AiUtils;

use GuzzleHttp\ClientInterface;

/**
 * Configuration options for the {@see AiUtils} client.
 *
 * All properties are optional; sensible defaults are applied by the
 * client when a given option is omitted.
 */
final class AiUtilsOptions
{
    /**
     * @param string|null $baseUrl Overrides the default API base URL
     *     (`https://developer-api.aiutils.io`). Useful for testing
     *     against a staging environment.
     * @param float $timeout Request timeout in seconds. Ignored if a
     *     custom `$httpClient` is supplied.
     * @param int $maxRetries Maximum number of retries on HTTP 429 or
     *     5xx responses, using exponential backoff. Defaults to 2.
     * @param ClientInterface|null $httpClient A pre-configured Guzzle
     *     client. When supplied, `$timeout` is ignored and this client
     *     is used verbatim — primarily intended for tests (e.g. with a
     *     `GuzzleHttp\Handler\MockHandler`) or custom proxy setups.
     */
    public function __construct(
        public readonly ?string $baseUrl = null,
        public readonly float $timeout = 60.0,
        public readonly int $maxRetries = 2,
        public readonly ?ClientInterface $httpClient = null,
    ) {
    }
}
