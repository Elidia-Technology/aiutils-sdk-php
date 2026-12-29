<?php

declare(strict_types=1);

namespace AiUtils\Internal;

use AiUtils\Exceptions\AiUtilsException;
use AiUtils\Exceptions\ApiException;
use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Psr\Http\Message\StreamInterface;

/**
 * Thin wrapper around Guzzle that implements the AiUtils SDK's request
 * lifecycle: header injection, JSON (de)serialization, error
 * classification, and retry-with-backoff on 429/5xx responses.
 *
 * Internal use only — resource classes talk to the API exclusively
 * through this class.
 *
 * @internal
 */
final class HttpTransport
{
    private readonly ClientInterface $http;
    private readonly string $baseUrl;

    public function __construct(
        private readonly string $apiKey,
        string $baseUrl,
        float $timeout,
        private readonly int $maxRetries,
        ?ClientInterface $httpClient,
        private readonly string $apiVersion,
        private readonly string $userAgent,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->http = $httpClient ?? new Client(['timeout' => $timeout]);
    }

    /**
     * Sends a JSON request and returns the decoded JSON response body
     * as an associative array. Retries on 429/5xx up to maxRetries.
     *
     * @param array<string, mixed>|\stdClass|null $body
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array|\stdClass|null $body = null): array
    {
        $raw = $this->requestRaw($method, $path, $body);
        return $this->decode($raw);
    }

    /**
     * Sends a JSON request with URL query parameters (GET semantics)
     * and returns the decoded JSON response body.
     *
     * @param array<string, mixed> $query
     * @return array<string, mixed>
     */
    public function requestWithQuery(string $path, array $query, string $method = 'GET'): array
    {
        $query = array_filter($query, static fn ($v) => $v !== null && $v !== '');
        if ($query !== []) {
            $path .= '?' . http_build_query($query);
        }
        return $this->request($method, $path);
    }

    /**
     * Sends a request and returns the raw response body as a string,
     * retrying on 429/5xx up to maxRetries with exponential backoff.
     *
     * @param array<string, mixed>|\stdClass|null $body
     */
    public function requestRaw(string $method, string $path, array|\stdClass|null $body = null): string
    {
        $lastException = null;

        for ($attempt = 0; $attempt <= $this->maxRetries; $attempt++) {
            if ($attempt > 0) {
                $this->backoff($attempt);
            }

            $options = ['headers' => $this->headers($body !== null)];
            if ($body !== null) {
                $options['json'] = $body;
            }

            try {
                $response = $this->http->request($method, $this->baseUrl . $path, $options);
                return (string) $response->getBody();
            } catch (RequestException $e) {
                if ($e->hasResponse()) {
                    $response = $e->getResponse();
                    $statusCode = $response->getStatusCode();
                    $detail = ErrorClassifier::extractErrorDetail((string) $response->getBody());
                    $retryAfterHeader = $response->getHeaderLine('Retry-After');
                    $retryAfter = $retryAfterHeader !== '' ? $retryAfterHeader : null;
                    $lastException = ErrorClassifier::classify($statusCode, $detail, $retryAfter);

                    $isRetryable = $statusCode === 429 || $statusCode >= 500;
                    if ($isRetryable && $attempt < $this->maxRetries) {
                        if ($retryAfter !== null && ctype_digit($retryAfter)) {
                            $this->sleepSeconds((int) $retryAfter);
                        }
                        continue;
                    }

                    throw $lastException;
                }

                // Network-level failure (no response received): retry.
                $lastException = new ApiException($e->getMessage(), 0, $e);
                continue;
            } catch (ConnectException $e) {
                $lastException = new ApiException($e->getMessage(), 0, $e);
                continue;
            }
        }

        throw $lastException ?? new ApiException('unknown error', 0);
    }

    /**
     * Opens a streaming (SSE) request and returns the raw response
     * body stream. Does not retry — streaming responses are consumed
     * incrementally by the caller.
     *
     * @param array<string, mixed>|\stdClass|null $body
     */
    public function requestStream(string $method, string $path, array|\stdClass|null $body = null): StreamInterface
    {
        $headers = $this->headers($body !== null);
        $headers['Accept'] = 'text/event-stream';

        $options = ['headers' => $headers, 'stream' => true];
        if ($body !== null) {
            $options['json'] = $body;
        }

        try {
            $response = $this->http->request($method, $this->baseUrl . $path, $options);
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $response = $e->getResponse();
                $detail = ErrorClassifier::extractErrorDetail((string) $response->getBody());
                $retryAfterHeader = $response->getHeaderLine('Retry-After');
                throw ErrorClassifier::classify(
                    $response->getStatusCode(),
                    $detail,
                    $retryAfterHeader !== '' ? $retryAfterHeader : null,
                );
            }
            throw new ApiException($e->getMessage(), 0, $e);
        }

        if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
            return $response->getBody();
        }

        $detail = ErrorClassifier::extractErrorDetail((string) $response->getBody());
        $retryAfterHeader = $response->getHeaderLine('Retry-After');
        throw ErrorClassifier::classify(
            $response->getStatusCode(),
            $detail,
            $retryAfterHeader !== '' ? $retryAfterHeader : null,
        );
    }

    /**
     * Sends a multipart/form-data request (used for file uploads) and
     * returns the decoded JSON response body. Does not retry.
     *
     * @param list<array{name: string, contents: mixed, filename?: string}> $multipart
     * @return array<string, mixed>
     */
    public function requestMultipart(string $method, string $path, array $multipart): array
    {
        $options = [
            'headers' => $this->headers(false),
            'multipart' => $multipart,
        ];

        try {
            $response = $this->http->request($method, $this->baseUrl . $path, $options);
        } catch (RequestException $e) {
            if ($e->hasResponse()) {
                $response = $e->getResponse();
                $detail = ErrorClassifier::extractErrorDetail((string) $response->getBody());
                $retryAfterHeader = $response->getHeaderLine('Retry-After');
                throw ErrorClassifier::classify(
                    $response->getStatusCode(),
                    $detail,
                    $retryAfterHeader !== '' ? $retryAfterHeader : null,
                );
            }
            throw new ApiException($e->getMessage(), 0, $e);
        }

        return $this->decode((string) $response->getBody());
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, string>
     */
    private function headers(bool $hasJsonBody): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $this->apiKey,
            'API-Version' => $this->apiVersion,
            'User-Agent' => $this->userAgent,
        ];

        if ($hasJsonBody) {
            $headers['Content-Type'] = 'application/json';
        }

        return $headers;
    }

    private function backoff(int $attempt): void
    {
        $seconds = 2 ** ($attempt - 1);
        $this->sleepSeconds($seconds);
    }

    private function sleepSeconds(int $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }
        usleep($seconds * 1_000_000);
    }
}
