<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;
use AiUtils\Internal\SseParser;

/**
 * Chat completions API — synchronous and streaming text generation
 * across every chat-capable model on the platform.
 */
final class ChatCompletions
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Sends a chat completion request and returns the full response.
     *
     * Pass `$responseFormat` (OpenAI JSON mode, e.g.
     * `['type' => 'json_object']`) to have the model return only valid JSON.
     *
     * A truthy `$request['stream']` is rejected: the gateway answers
     * `POST /v1/chat/completions` with SSE when `stream` is true, and this
     * method parses a single JSON reply, so the response would be unusable.
     * Use `stream()` for streaming responses.
     *
     * @param array{
     *     model: string,
     *     messages: list<array{role: string, content: string}>,
     *     temperature?: float,
     *     max_tokens?: int,
     *     top_p?: float,
     * } $request
     * @param array<string, mixed>|null $responseFormat
     * @throws \InvalidArgumentException if `$request['stream']` is truthy
     * @return array<string, mixed>
     */
    public function create(array $request, ?array $responseFormat = null): array
    {
        if (!empty($request['stream'])) {
            throw new \InvalidArgumentException(
                'aiutils: create(stream=true) is not supported: the gateway answers POST /v1/chat/completions '
                . 'with SSE when stream is true, and create() parses a single JSON reply. '
                . 'Use chat->stream() instead.'
            );
        }

        if ($responseFormat !== null) {
            $request['response_format'] = $responseFormat;
        }

        return $this->transport->request('POST', '/v1/chat/completions', $request);
    }

    /**
     * Sends a chat completion request and streams the response as a
     * sequence of decoded SSE chunks.
     *
     * Pass `$responseFormat` (OpenAI JSON mode, e.g.
     * `['type' => 'json_object']`) to have the model return only valid JSON.
     *
     * @param array{
     *     model: string,
     *     messages: list<array{role: string, content: string}>,
     *     temperature?: float,
     *     max_tokens?: int,
     *     top_p?: float,
     * } $request
     * @param array<string, mixed>|null $responseFormat
     * @return \Generator<int, array<string, mixed>>
     */
    public function stream(array $request, ?array $responseFormat = null): \Generator
    {
        if ($responseFormat !== null) {
            $request['response_format'] = $responseFormat;
        }
        $request['stream'] = true;
        $stream = $this->transport->requestStream('POST', '/v1/chat/completions/stream', $request);

        foreach (SseParser::events($stream) as $event) {
            if ($event['done']) {
                return;
            }
            $chunk = json_decode((string) $event['data'], true);
            if (!is_array($chunk)) {
                continue;
            }
            yield $chunk;
        }
    }
}
