<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * File upload API — used to attach local files (images, documents,
 * audio) to other API calls by reference.
 */
final class Files
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Returns all files previously uploaded by the developer.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $result = $this->transport->request('GET', '/v1/files');

        if (isset($result['files']) && is_array($result['files'])) {
            return array_values($result['files']);
        }
        if (isset($result['data']) && is_array($result['data'])) {
            return array_values($result['data']);
        }

        return [];
    }

    /**
     * Returns research decks this account has published, newest first.
     * Each entry carries the question its run answered, when it expires and an
     * `open_url` for fetching the HTML back.
     *
     * @return list<array<string, mixed>>
     */
    public function artifacts(int $limit = 50): array
    {
        $result = $this->transport->requestWithQuery('/v1/artifacts', [
            'limit' => $limit,
        ]);

        return $result['artifacts'] ?? [];
    }

    /**
     * Uploads a local file for use with other API endpoints.
     *
     * @throws \RuntimeException if the file cannot be opened.
     * @return array<string, mixed>
     */
    public function upload(string $filePath, string $purpose): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new \RuntimeException("aiutils: unable to open file: {$filePath}");
        }

        $handle = fopen($filePath, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("aiutils: unable to open file: {$filePath}");
        }

        try {
            return $this->transport->requestMultipart('POST', '/v1/files', [
                [
                    'name' => 'file',
                    'contents' => $handle,
                    'filename' => basename($filePath),
                ],
                [
                    'name' => 'purpose',
                    'contents' => $purpose,
                ],
            ]);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }
    }

    /**
     * Full record for one file (GET /v1/files/{id}). Owner-scoped.
     *
     * @return array<string, mixed>
     */
    public function metadata(string $fileId): array
    {
        return $this->transport->request('GET', '/v1/files/' . $fileId);
    }

    /**
     * A file's ORIGINAL bytes. Decryption and decompression happen
     * server-side and the checksum is verified before the bytes are returned,
     * so the result is byte-identical to what was uploaded.
     */
    public function download(string $fileId): string
    {
        return $this->transport->requestRaw('GET', '/v1/files/' . $fileId . '/content');
    }

    /**
     * Deletes a file and releases any vault space it held.
     *
     * @return array<string, mixed> the delete confirmation ({id, deleted}).
     */
    public function delete(string $fileId): array
    {
        return $this->transport->request('DELETE', '/v1/files/' . $fileId);
    }
}
