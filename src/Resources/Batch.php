<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Batch API — submit multiple requests for asynchronous processing.
 */
final class Batch
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Submits a batch of requests for asynchronous processing.
     *
     * @param list<array{method: string, path: string, body?: array<string, mixed>}> $requests
     * @return array<string, mixed>
     */
    public function create(array $requests): array
    {
        return $this->transport->request('POST', '/v1/batch', ['requests' => $requests]);
    }

    /**
     * Fetches the current status and results of a batch.
     *
     * @return array<string, mixed>
     */
    public function status(string $batchId): array
    {
        return $this->transport->request('GET', "/v1/batch/{$batchId}");
    }
}
