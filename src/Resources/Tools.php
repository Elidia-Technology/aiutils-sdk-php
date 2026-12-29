<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Tools API — the catalog of user-facing platform tools grouped by
 * genre, and the ability to execute a tool by slug.
 */
final class Tools
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Lists all tool genres available on the platform.
     *
     * @return list<array<string, mixed>>
     */
    public function genres(): array
    {
        $result = $this->transport->request('GET', '/v1/tools/genres');
        $genres = $result['genres'] ?? [];
        return is_array($genres) ? array_values($genres) : [];
    }

    /**
     * Runs a tool by slug with the given inputs.
     *
     * @param array<string, mixed>|null $inputs
     * @return array<string, mixed>
     */
    public function execute(string $toolSlug, ?array $inputs = null): array
    {
        return $this->transport->request('POST', "/v1/tools/{$toolSlug}/execute", [
            'inputs' => $inputs ?? [],
        ]);
    }
}
