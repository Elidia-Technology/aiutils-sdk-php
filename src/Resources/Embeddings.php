<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Embeddings API.
 */
final class Embeddings
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Generates embeddings for the given input (a string or list of strings).
     *
     * @param array{model?: string, input: mixed, encoding_format?: string} $request
     * @return array<string, mixed>
     */
    public function create(array $request): array
    {
        return $this->transport->request('POST', '/v1/embeddings', $request);
    }
}
