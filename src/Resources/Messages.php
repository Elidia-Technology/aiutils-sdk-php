<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;
use AiUtils\Internal\SseParser;
use Psr\Http\Message\StreamInterface;

/**
 * Anthropic Messages API — synchronous and streaming text generation in
 * the Anthropic Messages format (`/v1/messages` and `/v1/messages/stream`).
 *
 * The request and response shapes mirror the Anthropic Messages contract:
 * requests require a `model` and an integer `max_tokens`; the response is
 * an Anthropic Message object.
 */
final class Messages
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Sends a non-streaming Anthropic Messages request and returns the
     * full Message object.
     *
     * `$request` is passed through as the JSON body. `max_tokens` is
     * required by the gateway contract and is validated before the request
     * is sent.
     *
     * @param array{
     *     model: string,
     *     max_tokens: int,
     *     messages: list<array{role: string, content: string|list<array{type: string, text: string}>}>,
     *     system?: string,
     *     temperature?: float,
     *     top_p?: float,
     *     top_k?: int,
     *     stop_sequences?: list<string>,
     * } $request
     * @return array<string, mixed>
     */
    public function create(array $request): array
    {
        if (!isset($request['max_tokens']) || !is_int($request['max_tokens'])) {
            throw new \InvalidArgumentException('aiutils: messages create requires an integer max_tokens');
        }

        return $this->transport->request('POST', '/v1/messages', $request);
    }

    /**
     * Sends an Anthropic Messages request and streams the response as a
     * sequence of decoded SSE events.
     *
     * Each yielded value is the decoded `data` JSON of one SSE event. The
     * Anthropic stream is self-describing: every payload carries a `type`
     * field (`message_start`, `content_block_start`, `content_block_delta`,
     * `content_block_stop`, `message_delta`, `message_stop`) so callers can
     * reconstruct the full message. The stream terminates when the server
     * closes the SSE body (no `[DONE]` sentinel is used for Anthropic).
     *
     * @param array{
     *     model: string,
     *     max_tokens: int,
     *     messages: list<array{role: string, content: string|list<array{type: string, text: string}>}>,
     *     system?: string,
     *     temperature?: float,
     *     top_p?: float,
     *     top_k?: int,
     *     stop_sequences?: list<string>,
     * } $request
     * @return \Generator<int, array<string, mixed>>
     */
    public function stream(array $request): \Generator
    {
        if (!isset($request['max_tokens']) || !is_int($request['max_tokens'])) {
            throw new \InvalidArgumentException('aiutils: messages stream requires an integer max_tokens');
        }

        $request['stream'] = true;
        $stream = $this->transport->requestStream('POST', '/v1/messages/stream', $request);

        return $this->decodeEvents($stream);
    }

    /**
     * Decodes a `text/event-stream` body into a sequence of event payloads.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    private function decodeEvents(StreamInterface $stream): \Generator
    {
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
