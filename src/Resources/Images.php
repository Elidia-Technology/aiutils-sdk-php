<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Image generation API.
 */
final class Images
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Generates one or more images from a text prompt.
     *
     * @param array{model: string, prompt: string, n?: int, size?: string} $request
     * @return array<string, mixed>
     */
    public function generate(array $request): array
    {
        return $this->transport->request('POST', '/v1/images/generations', $request);
    }
}
