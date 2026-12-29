<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;
use AiUtils\Internal\SseParser;

/**
 * Async media generation API (image/video/audio/3D models that run
 * as background jobs rather than returning synchronously).
 */
final class Generations
{
    private const DEFAULT_TIMEOUT_SECONDS = 300;
    private const POLL_INTERVAL_SECONDS = 3;

    /**
     * Reports whether a generation status is still in progress. The gateway
     * vocabulary is "queued" / "running"; "processing" is the pre-E4 alias and
     * is accepted so a client polling an older gateway keeps working.
     */
    private static function isInflight(mixed $status): bool
    {
        return $status === 'queued' || $status === 'running' || $status === 'processing';
    }

    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Starts a generation. If `wait_for_completion` is set on the
     * request, polls {@see get()} until the generation reaches a terminal
     * state ("completed", "failed", "timeout", "cancelled") or the timeout
     * elapses.
     *
     * @param array{
     *     model: string,
     *     parameters: array<string, mixed>,
     *     wait_for_completion?: bool,
     *     timeout?: int,
     *     webhook_url?: string,
     * } $request
     * @return array<string, mixed>
     */
    public function create(array $request): array
    {
        $timeout = $request['timeout'] ?? 0;
        if (!is_int($timeout) || $timeout <= 0) {
            $timeout = self::DEFAULT_TIMEOUT_SECONDS;
        }
        $request['timeout'] = $timeout;

        $result = $this->transport->request('POST', '/v1/generations', $request);

        $waitForCompletion = (bool) ($request['wait_for_completion'] ?? false);
        if ($waitForCompletion && self::isInflight($result['status'] ?? null)) {
            $deadline = microtime(true) + $timeout;
            while (microtime(true) < $deadline) {
                usleep(self::POLL_INTERVAL_SECONDS * 1_000_000);
                $result = $this->get((string) $result['id']);
                if (!self::isInflight($result['status'] ?? null)) {
                    break;
                }
            }
        }

        return $result;
    }

    /**
     * Fetches the current state of a generation by ID.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return $this->transport->request('GET', "/v1/generations/{$id}");
    }

    /**
     * Opens an SSE stream of progress events for a generation.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function stream(string $id): \Generator
    {
        $stream = $this->transport->requestStream('GET', "/v1/generations/{$id}/stream");

        foreach (SseParser::events($stream) as $event) {
            if ($event['done']) {
                return;
            }
            $decoded = json_decode((string) $event['data'], true);
            if (!is_array($decoded)) {
                continue;
            }
            yield $decoded;
        }
    }
}
