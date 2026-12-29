<?php

declare(strict_types=1);

namespace AiUtils\Tests;

use AiUtils\AiUtils;
use AiUtils\AiUtilsOptions;
use AiUtils\Resources\Messages;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class MessagesTest extends TestCase
{
    /**
     * Builds an AiUtils client backed by a Guzzle MockHandler queue.
     * The optional $history array is populated with every
     * request/response pair the client makes, in order.
     *
     * @param list<Response|\Throwable> $queue
     * @param list<array{request: \Psr\Http\Message\RequestInterface, response: mixed}>|null $history
     */
    private function makeClient(array $queue, ?array &$history = null, int $maxRetries = 0): AiUtils
    {
        $history = [];
        $mock = new MockHandler($queue);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $httpClient = new Client(['handler' => $stack]);

        return new AiUtils('ak-dev-test', new AiUtilsOptions(
            maxRetries: $maxRetries,
            httpClient: $httpClient,
        ));
    }

    private function jsonResponse(int $status, array $data, array $headers = []): Response
    {
        return new Response(
            $status,
            array_merge(['Content-Type' => 'application/json'], $headers),
            json_encode($data, JSON_THROW_ON_ERROR),
        );
    }

    public function testClientExposesMessagesNamespace(): void
    {
        $client = new AiUtils('ak-dev-test');
        $this->assertInstanceOf(Messages::class, $client->messages);
    }

    public function testMessagesCreate(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'msg_01',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-3-5-haiku-20241022',
            'content' => [['type' => 'text', 'text' => 'Hello there!']],
            'stop_reason' => 'end_turn',
            'stop_sequence' => null,
            'usage' => ['input_tokens' => 10, 'output_tokens' => 15],
        ])], $history);

        $result = $client->messages->create([
            'model' => 'claude-3-5-haiku-20241022',
            'max_tokens' => 1024,
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ]);

        $this->assertSame('msg_01', $result['id']);
        $this->assertSame('message', $result['type']);
        $this->assertSame('Hello there!', $result['content'][0]['text']);
        $this->assertSame('end_turn', $result['stop_reason']);
        $this->assertSame(15, $result['usage']['output_tokens']);

        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/v1/messages', $history[0]['request']->getUri()->getPath());

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('claude-3-5-haiku-20241022', $body['model']);
        $this->assertSame(1024, $body['max_tokens']);
        $this->assertSame('user', $body['messages'][0]['role']);
    }

    public function testMessagesCreateSendsOptionalParams(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['id' => 'msg_02', 'type' => 'message'])], $history);

        $client->messages->create([
            'model' => 'claude-3-5-haiku-20241022',
            'max_tokens' => 256,
            'messages' => [['role' => 'user', 'content' => [['type' => 'text', 'text' => 'Hi']]]],
            'system' => 'You are a helpful assistant.',
            'temperature' => 0.7,
            'top_p' => 0.9,
            'top_k' => 5,
            'stop_sequences' => ['END'],
        ]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('You are a helpful assistant.', $body['system']);
        $this->assertSame(0.7, $body['temperature']);
        $this->assertSame(0.9, $body['top_p']);
        $this->assertSame(5, $body['top_k']);
        $this->assertSame(['END'], $body['stop_sequences']);
        $this->assertSame([['type' => 'text', 'text' => 'Hi']], $body['messages'][0]['content']);
    }

    public function testMessagesCreateRequiresMaxTokens(): void
    {
        $client = new AiUtils('ak-dev-test');

        $this->expectException(\InvalidArgumentException::class);
        $client->messages->create([
            'model' => 'claude-3-5-haiku-20241022',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ]);
    }

    public function testMessagesStream(): void
    {
        $sse = "event: message_start\n"
            . "data: {\"type\":\"message_start\",\"message\":{\"id\":\"msg_1\",\"type\":\"message\",\"role\":\"assistant\",\"model\":\"claude-3-5-haiku-20241022\",\"content\":[],\"stop_reason\":null,\"usage\":{\"input_tokens\":10,\"output_tokens\":0}}}\n\n"
            . "event: content_block_start\n"
            . "data: {\"type\":\"content_block_start\",\"index\":0,\"content_block\":{\"type\":\"text\",\"text\":\"\"}}\n\n"
            . "event: content_block_delta\n"
            . "data: {\"type\":\"content_block_delta\",\"index\":0,\"delta\":{\"type\":\"text_delta\",\"text\":\"Hello\"}}\n\n"
            . "event: content_block_delta\n"
            . "data: {\"type\":\"content_block_delta\",\"index\":0,\"delta\":{\"type\":\"text_delta\",\"text\":\" world\"}}\n\n"
            . "event: content_block_stop\n"
            . "data: {\"type\":\"content_block_stop\",\"index\":0}\n\n"
            . "event: message_delta\n"
            . "data: {\"type\":\"message_delta\",\"delta\":{\"stop_reason\":\"end_turn\"},\"usage\":{\"output_tokens\":10}}\n\n"
            . "event: message_stop\n"
            . "data: {\"type\":\"message_stop\"}\n\n";

        $client = $this->makeClient([
            new Response(200, ['Content-Type' => 'text/event-stream'], $sse),
        ], $history);

        $events = [];
        foreach ($client->messages->stream([
            'model' => 'claude-3-5-haiku-20241022',
            'max_tokens' => 512,
            'messages' => [['role' => 'user', 'content' => 'Hi']],
        ]) as $event) {
            $events[] = $event;
        }

        $this->assertCount(7, $events);
        $this->assertSame('message_start', $events[0]['type']);
        $this->assertSame('content_block_start', $events[1]['type']);
        $this->assertSame('content_block_delta', $events[2]['type']);
        $this->assertSame('text_delta', $events[2]['delta']['type']);
        $this->assertSame('Hello', $events[2]['delta']['text']);
        $this->assertSame(' world', $events[3]['delta']['text']);
        $this->assertSame('content_block_stop', $events[4]['type']);
        $this->assertSame('end_turn', $events[5]['delta']['stop_reason']);
        $this->assertSame('message_stop', $events[6]['type']);

        $this->assertSame('/v1/messages/stream', $history[0]['request']->getUri()->getPath());
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertTrue($body['stream']);
        $this->assertSame(512, $body['max_tokens']);
    }

    public function testMessagesStreamRequiresMaxTokens(): void
    {
        $client = new AiUtils('ak-dev-test');

        $this->expectException(\InvalidArgumentException::class);
        $client->messages->stream([
            'model' => 'claude-3-5-haiku-20241022',
            'messages' => [['role' => 'user', 'content' => 'Hi']],
        ]);
    }
}
