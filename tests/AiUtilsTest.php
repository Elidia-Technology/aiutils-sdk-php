<?php

declare(strict_types=1);

namespace AiUtils\Tests;

use AiUtils\AiUtils;
use AiUtils\AiUtilsOptions;
use AiUtils\Exceptions\ApiException;
use AiUtils\Exceptions\AuthenticationException;
use AiUtils\Exceptions\ForbiddenException;
use AiUtils\Exceptions\InsufficientDTException;
use AiUtils\Exceptions\ProviderException;
use AiUtils\Exceptions\RateLimitException;
use AiUtils\Internal\SseParser;
use AiUtils\Resources\Account;
use AiUtils\Resources\Audio;
use AiUtils\Resources\Batch;
use AiUtils\Resources\Billing;
use AiUtils\Resources\ChatCompletions;
use AiUtils\Resources\Embeddings;
use AiUtils\Resources\Files;
use AiUtils\Resources\Generations;
use AiUtils\Resources\Images;
use AiUtils\Resources\Models;
use AiUtils\Resources\Rag;
use AiUtils\Resources\Referrals;
use AiUtils\Resources\Teams;
use AiUtils\Resources\Tools;
use AiUtils\Resources\Usage;
use AiUtils\Resources\Vault;
use AiUtils\Resources\Wallet;
use AiUtils\Resources\Webhooks;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\TestCase;

final class AiUtilsTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = [];
    }

    /**
     * Builds an AiUtils client backed by a Guzzle MockHandler queue.
     * The optional $history array is populated with every
     * request/response pair the client makes, in order.
     *
     * @param list<Response|\Throwable> $queue
     * @param list<array{request: \Psr7\Message\RequestInterface, response: mixed}>|null $history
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

    // ── Client Init ─────────────────────────────────────────────────

    public function testOptionsDefaultConfig(): void
    {
        $options = new AiUtilsOptions();
        $this->assertNull($options->baseUrl);
        $this->assertSame(60.0, $options->timeout);
        $this->assertSame(2, $options->maxRetries);
        $this->assertNull($options->httpClient);
    }

    public function testOptionsCustomConfig(): void
    {
        $options = new AiUtilsOptions(baseUrl: 'https://staging.aiutils.io', timeout: 15.0, maxRetries: 5);
        $this->assertSame('https://staging.aiutils.io', $options->baseUrl);
        $this->assertSame(15.0, $options->timeout);
        $this->assertSame(5, $options->maxRetries);
    }

    public function testConstructorRejectsEmptyApiKey(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new AiUtils('');
    }

    public function testClientExposesAllNamespaces(): void
    {
        $client = new AiUtils('ak-dev-test');
        $this->assertInstanceOf(ChatCompletions::class, $client->chat);
        $this->assertInstanceOf(Images::class, $client->images);
        $this->assertInstanceOf(Embeddings::class, $client->embeddings);
        $this->assertInstanceOf(Generations::class, $client->generations);
        $this->assertInstanceOf(Models::class, $client->models);
        $this->assertInstanceOf(Wallet::class, $client->wallet);
        $this->assertInstanceOf(Vault::class, $client->vault);
        $this->assertInstanceOf(Audio::class, $client->audio);
        $this->assertInstanceOf(Account::class, $client->account);
        $this->assertInstanceOf(Billing::class, $client->billing);
        $this->assertInstanceOf(Rag::class, $client->rag);
        $this->assertInstanceOf(Webhooks::class, $client->webhooks);
        $this->assertInstanceOf(Files::class, $client->files);
        $this->assertInstanceOf(Tools::class, $client->tools);
        $this->assertInstanceOf(Batch::class, $client->batch);
        $this->assertInstanceOf(Teams::class, $client->teams);
        $this->assertInstanceOf(Usage::class, $client->usage);
        $this->assertInstanceOf(Referrals::class, $client->referrals);
    }

    public function testClientSendsAuthAndVersionHeaders(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['balance_dt' => 10])], $history);
        $client->wallet->balance();

        $request = $history[0]['request'];
        $this->assertSame('Bearer ak-dev-test', $request->getHeaderLine('Authorization'));
        $this->assertSame(AiUtils::API_VERSION, $request->getHeaderLine('API-Version'));
        $this->assertSame('aiutils-php/' . AiUtils::SDK_VERSION, $request->getHeaderLine('User-Agent'));
    }

    public function testClientStripsTrailingSlashFromBaseUrl(): void
    {
        $history = [];
        $mock = new MockHandler([$this->jsonResponse(200, ['balance_dt' => 10])]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $httpClient = new Client(['handler' => $stack]);

        $client = new AiUtils('ak-dev-test', new AiUtilsOptions(
            baseUrl: 'https://example.test/',
            maxRetries: 0,
            httpClient: $httpClient,
        ));
        $client->wallet->balance();

        $uri = (string) $history[0]['request']->getUri();
        $this->assertSame('https://example.test/v1/wallet/balance', $uri);
    }

    // ── Chat ────────────────────────────────────────────────────────

    public function testChatCreate(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'chatcmpl-1',
            'object' => 'chat.completion',
            'created' => 1710000000,
            'model' => 'gpt-4o-mini',
            'provider' => 'openai',
            'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 3, 'total_tokens' => 8, 'dt_consumed' => 0.5],
            'choices' => [[
                'index' => 0,
                'message' => ['role' => 'assistant', 'content' => 'Hi there!'],
                'finish_reason' => 'stop',
            ]],
        ])], $history);

        $result = $client->chat->create([
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
        ]);

        $this->assertSame('chatcmpl-1', $result['id']);
        $this->assertSame('Hi there!', $result['choices'][0]['message']['content']);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/v1/chat/completions', $history[0]['request']->getUri()->getPath());
    }

    public function testChatCreateWithParams(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['id' => 'x', 'choices' => []])], $history);

        $client->chat->create([
            'model' => 'gpt-4o-mini',
            'messages' => [['role' => 'user', 'content' => 'Hello']],
            'temperature' => 0.7,
            'max_tokens' => 100,
            'top_p' => 0.9,
        ]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(0.7, $body['temperature']);
        $this->assertSame(100, $body['max_tokens']);
        $this->assertSame(0.9, $body['top_p']);
    }

    public function testChatStream(): void
    {
        $sse = "data: {\"id\":\"1\",\"choices\":[{\"index\":0,\"delta\":{\"content\":\"Hi\"},\"finish_reason\":null}]}\n\n"
            . "data: {\"id\":\"1\",\"choices\":[{\"index\":0,\"delta\":{\"content\":\"!\"},\"finish_reason\":\"stop\"}]}\n\n"
            . "data: [DONE]\n\n";

        $client = $this->makeClient([
            new Response(200, ['Content-Type' => 'text/event-stream'], $sse),
        ], $history);

        $chunks = [];
        foreach ($client->chat->stream(['model' => 'gpt-4o-mini', 'messages' => []]) as $chunk) {
            $chunks[] = $chunk;
        }

        $this->assertCount(2, $chunks);
        $this->assertSame('Hi', $chunks[0]['choices'][0]['delta']['content']);
        $this->assertSame('/v1/chat/completions/stream', $history[0]['request']->getUri()->getPath());

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertTrue($body['stream']);
    }

    public function testChatCreateWithResponseFormat(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['id' => 'x', 'choices' => []])], $history);

        $client->chat->create(
            ['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => 'List three JSON keys']]],
            ['type' => 'json_object'],
        );

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(['type' => 'json_object'], $body['response_format']);
        $this->assertSame('/v1/chat/completions', $history[0]['request']->getUri()->getPath());
    }

    public function testChatCreateOmitsResponseFormatWhenUnset(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['id' => 'x', 'choices' => []])], $history);

        $client->chat->create(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => 'Hi']]]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertArrayNotHasKey('response_format', $body);
    }

    public function testChatStreamWithResponseFormat(): void
    {
        $sse = "data: {\"id\":\"1\",\"choices\":[{\"index\":0,\"delta\":{\"content\":\"{}\"},\"finish_reason\":\"stop\"}]}\n\n"
            . "data: [DONE]\n\n";

        $client = $this->makeClient([
            new Response(200, ['Content-Type' => 'text/event-stream'], $sse),
        ], $history);

        $chunks = [];
        foreach ($client->chat->stream(
            ['model' => 'gpt-4o-mini', 'messages' => []],
            ['type' => 'json_object'],
        ) as $chunk) {
            $chunks[] = $chunk;
        }

        $this->assertCount(1, $chunks);
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(['type' => 'json_object'], $body['response_format']);
        $this->assertTrue($body['stream']);
    }

    public function testChatCreateRejectsTruthyStreamWithoutRequest(): void
    {
        $client = $this->makeClient([], $history);

        try {
            $client->chat->create(['model' => 'gpt-4o', 'messages' => [], 'stream' => true]);
            $this->fail('Expected \InvalidArgumentException to be thrown for a truthy stream flag');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('aiutils: create(stream=true) is not supported', $e->getMessage());
            $this->assertStringContainsString('chat->stream', $e->getMessage());
        }

        // The guard must refuse the call before any request is sent — an empty
        // MockHandler queue would raise "queue empty" if create() reached the transport.
        $this->assertSame([], $history);
    }

    public function testChatCreateAllowsOmittedOrFalseStream(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse(200, ['id' => 'x', 'choices' => []]),
            $this->jsonResponse(200, ['id' => 'y', 'choices' => []]),
        ], $history);

        $first = $client->chat->create(['model' => 'gpt-4o', 'messages' => []]);
        $second = $client->chat->create(['model' => 'gpt-4o', 'messages' => [], 'stream' => false]);

        $this->assertSame('x', $first['id']);
        $this->assertSame('y', $second['id']);
        $this->assertCount(2, $history);

        $firstBody = json_decode((string) $history[0]['request']->getBody(), true);
        $secondBody = json_decode((string) $history[1]['request']->getBody(), true);
        $this->assertArrayNotHasKey('stream', $firstBody);
        $this->assertFalse($secondBody['stream']);
    }

    // ── Images ──────────────────────────────────────────────────────

    public function testImagesGenerate(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'created' => 1710000000,
            'data' => [['url' => 'https://cdn.aiutils.io/img1.png']],
        ])], $history);

        $result = $client->images->generate(['model' => 'flux-dev', 'prompt' => 'A sunset']);

        $this->assertSame('https://cdn.aiutils.io/img1.png', $result['data'][0]['url']);
        $this->assertSame('/v1/images/generations', $history[0]['request']->getUri()->getPath());
    }

    public function testImagesGenerateWithSize(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['created' => 1, 'data' => []])], $history);

        $client->images->generate(['model' => 'flux-dev', 'prompt' => 'A cat', 'n' => 2, 'size' => '1024x1024']);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(2, $body['n']);
        $this->assertSame('1024x1024', $body['size']);
    }

    // ── Audio ───────────────────────────────────────────────────────

    public function testAudioTranscribe(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'text' => 'Hello world',
            'model' => 'fal-whisper',
            'duration' => 1.4,
            'dt_consumed' => 3,
        ])], $history);

        $result = $client->audio->transcribe([
            'model' => 'fal-whisper',
            'audio_url' => 'https://cdn.aiutils.io/audio/meeting.mp3',
        ]);

        $this->assertSame('Hello world', $result['text']);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/v1/audio/transcriptions', $history[0]['request']->getUri()->getPath());

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('fal-whisper', $body['model']);
        $this->assertSame('https://cdn.aiutils.io/audio/meeting.mp3', $body['audio_url']);
    }

    public function testAudioTranscribeWithOptionalFields(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['text' => 'Bonjour'])], $history);

        $client->audio->transcribe([
            'model' => 'fal-whisper',
            'audio_url' => 'https://cdn.aiutils.io/audio/fr.mp3',
            'language' => 'fr',
            'prompt' => 'French legal transcript',
            'timeout' => 120,
        ]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('fr', $body['language']);
        $this->assertSame('French legal transcript', $body['prompt']);
        $this->assertSame(120, $body['timeout']);
    }

    // ── Embeddings ──────────────────────────────────────────────────

    public function testEmbeddingsCreate(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'object' => 'list',
            'data' => [['object' => 'embedding', 'index' => 0, 'embedding' => [0.1, 0.2, 0.3]]],
            'model' => 'bge-m3',
            'usage' => ['prompt_tokens' => 4, 'total_tokens' => 4],
        ])], $history);

        $result = $client->embeddings->create(['model' => 'bge-m3', 'input' => 'hello world']);

        $this->assertSame([0.1, 0.2, 0.3], $result['data'][0]['embedding']);
    }

    public function testEmbeddingsCreateArrayInput(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['object' => 'list', 'data' => []])], $history);

        $client->embeddings->create(['model' => 'bge-m3', 'input' => ['a', 'b', 'c']]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(['a', 'b', 'c'], $body['input']);
    }

    // ── Generations ─────────────────────────────────────────────────

    public function testGenerationsCreateWaitForCompletion(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'gen-1',
            'status' => 'completed',
            'model' => 'elidia-2:flux/dev',
            'download_urls' => ['https://cdn.aiutils.io/img.png'],
            'dt_consumed' => 5.0,
            'created_at' => 1710000000.0,
        ])], $history);

        $result = $client->generations->create([
            'model' => 'elidia-2:flux/dev',
            'parameters' => ['prompt' => 'Sunset'],
            'wait_for_completion' => true,
        ]);

        $this->assertSame('completed', $result['status']);
        $this->assertEquals(5.0, $result['dt_consumed']);
    }

    public function testGenerationsGet(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'gen-1', 'status' => 'completed', 'model' => 'x', 'created_at' => 1.0,
        ])], $history);

        $result = $client->generations->get('gen-1');

        $this->assertSame('gen-1', $result['id']);
        $this->assertSame('/v1/generations/gen-1', $history[0]['request']->getUri()->getPath());
    }

    public function testGenerationsCreateNoWait(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'gen-2',
            'status' => 'processing',
            'model' => 'kling-video',
            'dt_reserved' => 50.0,
            'created_at' => 1.0,
        ])], $history);

        $result = $client->generations->create([
            'model' => 'kling-video',
            'parameters' => ['prompt' => 'Ocean'],
            'wait_for_completion' => false,
        ]);

        $this->assertSame('processing', $result['status']);
        $this->assertEquals(50.0, $result['dt_reserved']);
    }

    public function testGenerationsStream(): void
    {
        $sse = "data: {\"status\":\"processing\",\"elapsed_s\":3}\n\n"
            . "data: {\"status\":\"completed\",\"elapsed_s\":10}\n\n"
            . "data: [DONE]\n\n";

        $client = $this->makeClient([
            new Response(200, ['Content-Type' => 'text/event-stream'], $sse),
        ], $history);

        $events = [];
        foreach ($client->generations->stream('gen-1') as $event) {
            $events[] = $event;
        }

        $this->assertCount(2, $events);
        $this->assertSame('completed', $events[1]['status']);
        $this->assertSame('/v1/generations/gen-1/stream', $history[0]['request']->getUri()->getPath());
    }

    // ── Models ──────────────────────────────────────────────────────

    public function testModelsList(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'models' => [['id' => 'gpt-4o-mini', 'source' => 'openai', 'vendor' => 'openai', 'name' => 'GPT-4o mini', 'label' => 'GPT-4o mini', 'modality' => 'text', 'pricing' => ['unit' => 'token', 'free' => false]]],
            'total' => 1, 'page' => 1, 'page_size' => 20,
        ])], $history);

        $result = $client->models->list(['category' => 'chat', 'vendor' => 'openai', 'page' => 1, 'page_size' => 20]);

        $this->assertCount(1, $result['models']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('category=chat', $query);
        $this->assertStringContainsString('vendor=openai', $query);
    }

    public function testModelsGet(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'model' => ['id' => 'gpt-4o-mini', 'source' => 'openai', 'vendor' => 'openai', 'name' => 'x', 'label' => 'x', 'modality' => 'text', 'pricing' => ['unit' => 'token', 'free' => false]],
        ])], $history);

        $result = $client->models->get('gpt-4o-mini');

        $this->assertSame('gpt-4o-mini', $result['model']['id']);
        $this->assertSame('/v1/models/gpt-4o-mini', $history[0]['request']->getUri()->getPath());
    }

    public function testModelsPricing(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'model' => 'flux-dev', 'estimated_dt' => 2.5, 'estimated_usd' => 0.03, 'unit' => 'image',
        ])], $history);

        $result = $client->models->pricing('flux-dev', ['n' => 1, 'size' => '1024x1024']);

        $this->assertSame(2.5, $result['estimated_dt']);
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('flux-dev', $body['model']);
        $this->assertSame(1, $body['parameters']['n']);
    }

    public function testModelsGetPricing(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'model_id' => 'gpt-4o-mini',
            'pricing' => ['credits' => 1.54, 'unit' => '1M tokens (in)', 'free' => false],
            'usd_to_dt' => 300,
        ])], $history);

        $result = $client->models->getPricing('gpt-4o-mini');

        $this->assertSame('gpt-4o-mini', $result['model_id']);
        $this->assertSame(1.54, $result['pricing']['credits']);
        $this->assertSame(300, $result['usd_to_dt']);
        $this->assertSame('/v1/models/gpt-4o-mini/pricing', $history[0]['request']->getUri()->getPath());
    }

    public function testModelsListNoParams(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['models' => [], 'total' => 0, 'page' => 1, 'page_size' => 20])], $history);

        $client->models->list();

        $this->assertSame('', $history[0]['request']->getUri()->getQuery());
    }

    // ── Wallet ──────────────────────────────────────────────────────

    public function testWalletBalance(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'balance_dt' => 100.0, 'subscription_dt' => 80.0, 'payg_dt' => 20.0,
            'daily_dt_limit' => null, 'daily_dt_used' => 5.0,
            'lifetime_earned_dt' => 200.0, 'lifetime_spent_dt' => 100.0,
        ])], $history);

        $result = $client->wallet->balance();

        $this->assertEquals(100.0, $result['balance_dt']);
    }

    public function testWalletTransactions(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'transactions' => [
                ['id' => 't1', 'amount_dt' => -5.0, 'balance_after_dt' => 95.0, 'type' => 'debit', 'description' => 'chat', 'reference_id' => null, 'created_at' => '2026-01-01T00:00:00Z'],
            ],
            'has_more' => false,
        ])], $history);

        $result = $client->wallet->transactions(10, null);

        $this->assertCount(1, $result['transactions']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('limit=10', $query);
    }

    public function testWalletTransactionsAutoPaginate(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse(200, [
                'transactions' => [
                    ['id' => 't1', 'amount_dt' => -1.0, 'balance_after_dt' => 9.0, 'type' => 'debit', 'description' => 'a', 'reference_id' => null, 'created_at' => '2026-01-01T00:00:00Z'],
                ],
                'has_more' => true,
            ]),
            $this->jsonResponse(200, [
                'transactions' => [
                    ['id' => 't2', 'amount_dt' => -1.0, 'balance_after_dt' => 8.0, 'type' => 'debit', 'description' => 'b', 'reference_id' => null, 'created_at' => '2026-01-02T00:00:00Z'],
                ],
                'has_more' => false,
            ]),
        ], $history);

        $result = $client->wallet->transactionsAutoPaginate(1);

        $this->assertCount(2, $result['transactions']);
        $this->assertFalse($result['has_more']);
        $this->assertCount(2, $history);
        $secondQuery = $history[1]['request']->getUri()->getQuery();
        $this->assertStringContainsString('after=2026-01-01T00%3A00%3A00Z', $secondQuery);
    }

    public function testWalletSetAlertThreshold(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['status' => 'ok'])], $history);

        $client->wallet->setAlertThreshold(50);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(50, $body['threshold_dt']);
    }

    public function testWalletEstimateCost(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'model' => 'gpt-4o-mini', 'estimated_dt' => 0.1, 'estimated_usd' => 0.001, 'unit' => 'token',
        ])], $history);

        $result = $client->wallet->estimateCost('gpt-4o-mini', ['max_tokens' => 100]);

        $this->assertSame(0.1, $result['estimated_dt']);
    }

    // ── Billing ─────────────────────────────────────────────────────

    public function testBillingListPacks(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'packs' => [['slug' => 'starter', 'name' => 'Starter', 'dt_amount' => 100, 'bonus_dt' => 10, 'total_dt' => 110, 'price_usd' => 5.0, 'price_inr' => 400.0, 'gst_inr' => 72.0, 'total_inr' => 472.0, 'bonus_pct' => 10]],
        ])], $history);

        $packs = $client->billing->listPacks();

        $this->assertCount(1, $packs);
        $this->assertSame('starter', $packs[0]['slug']);
    }

    public function testBillingCheckout(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'checkout_url' => 'https://pay.aiutils.io/x', 'order_id' => 'ord-1', 'session_id' => 'sess-1',
            'pack_slug' => 'starter', 'amount_inr' => 472.0, 'dt_amount' => 110,
        ])], $history);

        $result = $client->billing->checkout('starter');

        $this->assertSame('ord-1', $result['order_id']);
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('starter', $body['pack_slug']);
    }

    public function testBillingGetInvoice(): void
    {
        $client = $this->makeClient([new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.4 fake invoice bytes')], $history);

        $invoice = $client->billing->getInvoice('tx-1');

        $this->assertSame('%PDF-1.4 fake invoice bytes', $invoice);
        $this->assertSame('/v1/billing/invoice/tx-1', $history[0]['request']->getUri()->getPath());
    }

    public function testBillingGetInvoiceEmpty(): void
    {
        $client = $this->makeClient([new Response(200, [], '')], $history);

        $invoice = $client->billing->getInvoice('tx-2');

        $this->assertSame('', $invoice);
    }

    public function testBillingReconcileCheckout(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'checked' => 2, 'completed' => ['ord-1'], 'dt_credited' => 110,
        ])], $history);

        $result = $client->billing->reconcileCheckout();

        $this->assertSame(2, $result['checked']);
        $this->assertSame(['ord-1'], $result['completed']);
        $this->assertSame(110, $result['dt_credited']);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/v1/billing/checkout/reconcile', $history[0]['request']->getUri()->getPath());
        // The gateway expects a JSON object body, not an empty array `[]`.
        $this->assertSame('{}', (string) $history[0]['request']->getBody());
    }

    // ── Account ─────────────────────────────────────────────────────

    public function testAccountMe(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'dev-1234', 'portal_user_id' => 7, 'display_name' => 'Ada Dev',
            'avatar_url' => null, 'account_type' => 'developer', 'is_sandbox' => false,
            'is_verified_developer' => true, 'status' => 'active', 'created_at' => '2026-01-01T00:00:00Z',
        ])], $history);

        $result = $client->account->me();

        $this->assertSame('dev-1234', $result['id']);
        $this->assertSame('Ada Dev', $result['display_name']);
        $this->assertSame('/v1/account', $history[0]['request']->getUri()->getPath());
    }

    public function testAccountAudit(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'count' => 1,
            'entries' => [['id' => 'e1', 'resource_type' => 'vault', 'action' => 'vault.subscribed']],
            'note' => null,
        ])], $history);

        $entries = $client->account->audit('vault', 'vault.subscribed', 20);

        $this->assertCount(1, $entries);
        $this->assertSame('vault', $entries[0]['resource_type']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('limit=20', $query);
        $this->assertStringContainsString('resource_type=vault', $query);
        $this->assertStringContainsString('action=vault.subscribed', $query);
    }

    public function testAccountNotifications(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'count' => 1, 'unread' => 1,
            'items' => [['id' => 'n1', 'type' => 'vault', 'title' => 'Vault renewed', 'is_read' => false, 'created_at' => 'x']],
        ])], $history);

        $result = $client->account->notifications(true, 10);

        $this->assertSame(1, $result['unread']);
        $this->assertCount(1, $result['items']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('unread_only=true', $query);
        $this->assertStringContainsString('limit=10', $query);
    }

    public function testAccountMarkNotificationsRead(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['marked' => 3])], $history);

        $marked = $client->account->markNotificationsRead();

        $this->assertSame(3, $marked);
        // An empty JSON object `{}` — an empty array would serialize to `[]`
        // and be rejected by the gateway (422).
        $this->assertSame('{}', (string) $history[0]['request']->getBody());
        $this->assertSame('/v1/notifications/read', $history[0]['request']->getUri()->getPath());
    }

    public function testAccountMarkNotificationsReadWithId(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['marked' => 1])], $history);

        $marked = $client->account->markNotificationsRead('ntf-123');

        $this->assertSame(1, $marked);
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame(['notification_id' => 'ntf-123'], $body);
    }

    public function testAccountDisplayLabel(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'dev-1234567890', 'display_name' => 'Ada Dev', 'status' => 'active',
        ])], $history);

        $this->assertSame('Ada Dev', $client->account->displayLabel());
    }

    public function testAccountDisplayLabelFallsBackToIdPrefix(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'dev-1234567890', 'display_name' => null, 'status' => 'active',
        ])], $history);

        $this->assertSame('Account dev-1234', $client->account->displayLabel());
    }

    // ── Vault ───────────────────────────────────────────────────────

    public function testVaultTiers(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'tiers' => [
                ['tier' => 'vault_15', 'capacity_bytes' => 16106127360, 'price_dt' => 2000],
                ['tier' => 'vault_50', 'capacity_bytes' => 53687091200, 'price_dt' => 5000],
            ],
            'period_days' => 30,
        ])], $history);

        $tiers = $client->vault->tiers();

        $this->assertCount(2, $tiers);
        $this->assertSame('vault_15', $tiers[0]['tier']);
        $this->assertSame('/v1/vault/tiers', $history[0]['request']->getUri()->getPath());
    }

    public function testVaultGet(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'vault' => ['tier' => 'vault_50', 'bytes_used' => 100, 'bytes_available' => 5000],
            'note' => null,
        ])], $history);

        $result = $client->vault->get();

        $this->assertSame('vault_50', $result['tier']);
        $this->assertSame('/v1/vault', $history[0]['request']->getUri()->getPath());
    }

    public function testVaultGetReturnsNullWhenNoSubscription(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['vault' => null, 'note' => 'No vault.'])], $history);

        $this->assertNull($client->vault->get());
    }

    public function testVaultSubscribe(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['status' => 'active', 'tier' => 'vault_15'])], $history);

        $result = $client->vault->subscribe('vault_15');

        $this->assertSame('active', $result['status']);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('vault_15', $body['tier']);
    }

    public function testVaultSubscribeRejectsUnknownTier(): void
    {
        $client = new AiUtils('ak-dev-test');

        $this->expectException(\InvalidArgumentException::class);
        $client->vault->subscribe('vault_999');
    }

    public function testVaultChangeTier(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['status' => 'active', 'tier' => 'vault_500'])], $history);

        $result = $client->vault->changeTier('vault_500');

        $this->assertSame('vault_500', $result['tier']);
        $this->assertSame('PATCH', $history[0]['request']->getMethod());
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('vault_500', $body['tier']);
    }

    public function testVaultCancelAndResume(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse(200, ['cancelled' => true, 'status' => 'cancelled']),
            $this->jsonResponse(200, ['status' => 'active', 'tier' => 'vault_15']),
        ], $history);

        $client->vault->cancel();
        $result = $client->vault->resume();

        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame('/v1/vault', $history[0]['request']->getUri()->getPath());
        $this->assertSame('POST', $history[1]['request']->getMethod());
        $this->assertSame('/v1/vault/resume', $history[1]['request']->getUri()->getPath());
        $this->assertSame('active', $result['status']);
    }

    public function testVaultCharges(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'count' => 1,
            'charges' => [['id' => 'c1', 'amount_dt' => -2000, 'kind' => 'subscription']],
        ])], $history);

        $charges = $client->vault->charges(25);

        $this->assertCount(1, $charges);
        $this->assertSame('c1', $charges[0]['id']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('limit=25', $query);
    }

    // ── Webhooks ────────────────────────────────────────────────────

    public function testWebhooksGetConfig(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'url' => 'https://example.com/hook', 'events' => ['generation.completed'], 'secret' => 'whsec_1', 'is_active' => true,
        ])], $history);

        $result = $client->webhooks->getConfig();

        $this->assertTrue($result['is_active']);
    }

    public function testWebhooksSetConfig(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'url' => 'https://example.com/hook', 'events' => ['generation.completed'], 'secret' => null, 'is_active' => true,
        ])], $history);

        $client->webhooks->setConfig(['url' => 'https://example.com/hook', 'events' => ['generation.completed']]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('https://example.com/hook', $body['url']);
    }

    public function testWebhooksDeleteConfig(): void
    {
        $client = $this->makeClient([new Response(204)], $history);

        $client->webhooks->deleteConfig();

        $this->assertSame('DELETE', $history[0]['request']->getMethod());
    }

    public function testWebhooksListDeliveries(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'deliveries' => [
                ['id' => 'd1', 'event' => 'generation.completed', 'url' => 'https://x', 'status' => 'success', 'response_code' => 200, 'created_at' => '2026-01-01T00:00:00Z', 'generation_id' => 'gen-1'],
            ],
            'has_more' => false,
        ])], $history);

        $result = $client->webhooks->listDeliveries(5, null);

        $this->assertCount(1, $result['deliveries']);
    }

    public function testWebhooksListDeliveriesAutoPaginate(): void
    {
        $client = $this->makeClient([
            $this->jsonResponse(200, [
                'deliveries' => [['id' => 'd1', 'event' => 'e', 'url' => 'u', 'status' => 's', 'response_code' => 200, 'created_at' => '2026-01-01T00:00:00Z', 'generation_id' => null]],
                'has_more' => true,
            ]),
            $this->jsonResponse(200, [
                'deliveries' => [['id' => 'd2', 'event' => 'e', 'url' => 'u', 'status' => 's', 'response_code' => 200, 'created_at' => '2026-01-02T00:00:00Z', 'generation_id' => null]],
                'has_more' => false,
            ]),
        ], $history);

        $result = $client->webhooks->listDeliveriesAutoPaginate(1);

        $this->assertCount(2, $result['deliveries']);
        $this->assertFalse($result['has_more']);
    }

    // ── RAG ─────────────────────────────────────────────────────────

    public function testRagCreateCollection(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'c1', 'name' => 'handbook', 'kind' => 'user', 'document_count' => 0, 'chunk_count' => 0,
        ])], $history);

        $result = $client->rag->createCollection('handbook', 'user', 'HR handbook');

        $this->assertSame('c1', $result['id']);
        $this->assertSame('/v1/rag/collections', $history[0]['request']->getUri()->getPath());
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('handbook', $body['name']);
        $this->assertSame('user', $body['kind']);
        $this->assertSame('HR handbook', $body['description']);
    }

    public function testRagListCollections(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'collections' => [['id' => 'c1', 'name' => 'handbook', 'kind' => 'user', 'document_count' => 2, 'chunk_count' => 10]],
            'total' => 1,
        ])], $history);

        $collections = $client->rag->listCollections();

        $this->assertCount(1, $collections);
        $this->assertSame('handbook', $collections[0]['name']);
    }

    public function testRagDeleteCollection(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['deleted' => true, 'collection' => 'handbook'])], $history);

        $result = $client->rag->deleteCollection('handbook');

        $this->assertTrue($result['deleted']);
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame('/v1/rag/collections/handbook', $history[0]['request']->getUri()->getPath());
    }

    public function testRagIngest(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'document_id' => 'doc-1', 'collection' => 'handbook', 'chunks' => 4, 'skipped' => false,
        ])], $history);

        $result = $client->rag->ingest('handbook', 'The refund policy is...', 'Refund policy', 'text', 'hr/refunds', 'user', ['lang' => 'en']);

        $this->assertSame('doc-1', $result['document_id']);
        $this->assertSame('/v1/rag/ingest', $history[0]['request']->getUri()->getPath());
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('handbook', $body['collection']);
        $this->assertSame('The refund policy is...', $body['content']);
        $this->assertSame('Refund policy', $body['title']);
        $this->assertSame('text', $body['source_type']);
        $this->assertSame('hr/refunds', $body['source_ref']);
        $this->assertSame('user', $body['kind']);
        $this->assertSame(['lang' => 'en'], $body['meta']);
    }

    public function testRagSearch(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'results' => [['id' => 'hit-1', 'content' => 'the policy text', 'score' => 0.85]],
            'count' => 1, 'query' => 'refunds',
        ])], $history);

        $results = $client->rag->search('how do refunds work?', 'handbook', 10, 0.8, true, true);

        $this->assertCount(1, $results);
        $this->assertSame('hit-1', $results[0]['id']);
        $this->assertSame('/v1/rag/search', $history[0]['request']->getUri()->getPath());
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('how do refunds work?', $body['query']);
        $this->assertSame('handbook', $body['collection']);
        $this->assertSame(10, $body['top_k']);
        $this->assertSame(0.8, $body['semantic_weight']);
        $this->assertTrue($body['rerank']);
        $this->assertTrue($body['include_self_learning']);
    }

    public function testRagCorpora(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'corpora' => [['name' => 'us_legal', 'family' => 'legal', 'approx_rows' => 120000]],
            'count' => 1, 'total_approx_rows' => 120000, 'families' => ['legal'],
        ])], $history);

        $corpora = $client->rag->corpora('legal', true);

        $this->assertCount(1, $corpora);
        $this->assertSame('us_legal', $corpora[0]['name']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('samples=true', $query);
        $this->assertStringContainsString('family=legal', $query);
    }

    public function testRagSearchCorpora(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'hits' => [['corpus' => 'us_legal', 'content' => 'section 5', 'similarity' => 0.92]],
            'returned_nothing' => [], 'count' => 1,
        ])], $history);

        $result = $client->rag->searchCorpora('what is section 5?', ['us_legal'], 8, 0.5);

        $this->assertCount(1, $result['hits']);
        $this->assertSame('/v1/rag/corpora/search', $history[0]['request']->getUri()->getPath());
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('what is section 5?', $body['query']);
        $this->assertSame(['us_legal'], $body['corpora']);
        $this->assertSame(8, $body['top_k']);
        $this->assertSame(0.5, $body['min_similarity']);
    }

    public function testRagListDocuments(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'documents' => [['id' => 'doc-1', 'title' => 'Refund policy', 'collection' => 'handbook', 'source_type' => 'text']],
            'total' => 1,
        ])], $history);

        $documents = $client->rag->listDocuments('handbook');

        $this->assertCount(1, $documents);
        $this->assertSame('doc-1', $documents[0]['id']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('collection=handbook', $query);
    }

    // ── Files ───────────────────────────────────────────────────────

    public function testFilesList(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'files' => [['id' => 'file-1', 'filename' => 'a.txt', 'purpose' => 'assistants', 'bytes' => 10, 'created_at' => '2026-01-01T00:00:00Z']],
        ])], $history);

        $files = $client->files->list();

        $this->assertCount(1, $files);
        $this->assertSame('file-1', $files[0]['id']);
    }

    public function testFilesArtifacts(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'artifacts' => [
                ['id' => 'file-1', 'filename' => 'deck.html', 'question' => 'Is X better than Y?', 'open_url' => '/v1/files/file-1/content'],
            ],
            'count' => 1,
        ])], $history);

        $artifacts = $client->files->artifacts(25);

        $this->assertCount(1, $artifacts);
        $this->assertSame('deck.html', $artifacts[0]['filename']);
        $this->assertSame('/v1/artifacts', $history[0]['request']->getUri()->getPath());
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('limit=25', $query);
    }

    public function testFilesUpload(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'aiutils_test_');
        $this->tempFiles[] = $path;
        file_put_contents($path, 'hello world');

        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'file-2', 'filename' => basename($path), 'purpose' => 'assistants', 'bytes' => 11, 'created_at' => '2026-01-01T00:00:00Z',
        ])], $history);

        $result = $client->files->upload($path, 'assistants');

        $this->assertSame('file-2', $result['id']);
        $this->assertStringContainsString('multipart/form-data', $history[0]['request']->getHeaderLine('Content-Type'));
    }

    public function testFilesUploadMissingFileThrows(): void
    {
        $client = new AiUtils('ak-dev-test');

        $this->expectException(\RuntimeException::class);
        $client->files->upload('/nonexistent/path/does-not-exist.txt', 'assistants');
    }

    public function testFilesMetadata(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'file-1',
            'filename' => 'report.pdf',
            'content_type' => 'application/pdf',
            'bytes_stored' => 512,
            'bytes_original' => 1024,
            'compression' => 'zstd',
            'checksum_sha256' => 'abc123',
            'encrypted' => true,
            'created_at' => 1750000000,
            'expires_at' => null,
            'vaulted' => true,
            'project_id' => 'proj-1',
            'uploaded_by_key_id' => 'key-1',
            'purpose' => 'general',
        ])], $history);

        $meta = $client->files->metadata('file-1');

        $this->assertSame('report.pdf', $meta['filename']);
        $this->assertSame('abc123', $meta['checksum_sha256']);
        $this->assertTrue($meta['encrypted']);
        $this->assertTrue($meta['vaulted']);
        $this->assertNull($meta['expires_at']);
        $this->assertSame('/v1/files/file-1', $history[0]['request']->getUri()->getPath());
    }

    public function testFilesDownload(): void
    {
        $client = $this->makeClient([
            new Response(200, ['Content-Type' => 'application/pdf'], '%PDF-1.4 fake contents'),
        ], $history);

        $data = $client->files->download('file-1');

        $this->assertSame('%PDF-1.4 fake contents', $data);
        $this->assertSame('/v1/files/file-1/content', $history[0]['request']->getUri()->getPath());
    }

    public function testFilesDelete(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'file-1',
            'deleted' => true,
        ])], $history);

        $result = $client->files->delete('file-1');

        $this->assertTrue($result['deleted']);
        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame('/v1/files/file-1', $history[0]['request']->getUri()->getPath());
    }

    // ── Tools ───────────────────────────────────────────────────────

    public function testToolsGenres(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'genres' => [['slug' => 'writing', 'name' => 'Writing', 'tools' => [['slug' => 'blog-writer', 'name' => 'Blog Writer']]]],
        ])], $history);

        $genres = $client->tools->genres();

        $this->assertCount(1, $genres);
        $this->assertSame('writing', $genres[0]['slug']);
    }

    public function testToolsExecute(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'status' => 'completed', 'generation_id' => 'gen-1', 'output' => ['text' => 'result'],
        ])], $history);

        $result = $client->tools->execute('blog-writer', ['topic' => 'AI']);

        $this->assertSame('completed', $result['status']);
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('AI', $body['inputs']['topic']);
        $this->assertSame('/v1/tools/blog-writer/execute', $history[0]['request']->getUri()->getPath());
    }

    public function testToolsExecuteNilInputs(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['status' => 'completed'])], $history);

        $client->tools->execute('blog-writer');

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame([], $body['inputs']);
    }

    // ── Batch ───────────────────────────────────────────────────────

    public function testBatchCreate(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'batch_id' => 'batch-1', 'status' => 'processing', 'created_at' => '2026-01-01T00:00:00Z',
        ])], $history);

        $result = $client->batch->create([
            ['method' => 'POST', 'path' => '/v1/chat/completions', 'body' => ['model' => 'gpt-4o-mini']],
        ]);

        $this->assertSame('batch-1', $result['batch_id']);
    }

    public function testBatchStatus(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'batch_id' => 'batch-1', 'status' => 'completed',
            'results' => [['status' => 200, 'body' => ['ok' => true]]],
            'created_at' => '2026-01-01T00:00:00Z',
        ])], $history);

        $result = $client->batch->status('batch-1');

        $this->assertSame('completed', $result['status']);
        $this->assertSame('/v1/batch/batch-1', $history[0]['request']->getUri()->getPath());
    }

    public function testBatchCreateMultiple(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['batch_id' => 'batch-2', 'status' => 'processing', 'created_at' => 'x'])], $history);

        $client->batch->create([
            ['method' => 'POST', 'path' => '/v1/chat/completions'],
            ['method' => 'POST', 'path' => '/v1/embeddings'],
        ]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertCount(2, $body['requests']);
    }

    // ── Teams ───────────────────────────────────────────────────────

    public function testTeamsCreate(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'team-1', 'name' => 'Engineering', 'owner_id' => 'dev-1', 'members' => [], 'created_at' => '2026-01-01T00:00:00Z',
        ])], $history);

        $result = $client->teams->create('Engineering');

        $this->assertSame('team-1', $result['id']);
    }

    public function testTeamsList(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'teams' => [['id' => 'team-1', 'name' => 'Eng', 'owner_id' => 'dev-1', 'members' => [], 'created_at' => 'x']],
        ])], $history);

        $teams = $client->teams->list();

        $this->assertCount(1, $teams);
    }

    public function testTeamsGet(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'team-1', 'name' => 'Eng', 'owner_id' => 'dev-1', 'members' => [], 'created_at' => 'x',
        ])], $history);

        $result = $client->teams->get('team-1');

        $this->assertSame('team-1', $result['id']);
        $this->assertSame('/v1/teams/team-1', $history[0]['request']->getUri()->getPath());
    }

    public function testTeamsAddMember(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['status' => 'ok'])], $history);

        $client->teams->addMember('team-1', 'dev-2', 'admin');

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('dev-2', $body['developer_id']);
        $this->assertSame('admin', $body['role']);
    }

    public function testTeamsAddMemberDefaultsRole(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['status' => 'ok'])], $history);

        $client->teams->addMember('team-1', 'dev-2');

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('member', $body['role']);
    }

    public function testTeamsRemoveMember(): void
    {
        $client = $this->makeClient([new Response(204)], $history);

        $client->teams->removeMember('team-1', 'dev-2');

        $this->assertSame('DELETE', $history[0]['request']->getMethod());
        $this->assertSame('/v1/teams/team-1/members/dev-2', $history[0]['request']->getUri()->getPath());
    }

    public function testTeamsAssignKey(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['status' => 'ok'])], $history);

        $client->teams->assignKey('key-1', 'team-1');

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('key-1', $body['key_id']);
        $this->assertSame('team-1', $body['team_id']);
    }

    public function testTeamsListKeys(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'keys' => [['key_id' => 'key-1', 'prefix' => 'ak-', 'scopes' => ['chat'], 'created_at' => 'x']],
        ])], $history);

        $keys = $client->teams->listKeys('team-1');

        $this->assertCount(1, $keys);
    }

    // ── Usage ───────────────────────────────────────────────────────

    public function testUsageRequests(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'requests' => [['id' => 'r1', 'model' => 'gpt-4o-mini', 'endpoint' => '/v1/chat/completions', 'status' => 200, 'dt_consumed' => 0.1, 'tokens_input' => 5, 'tokens_output' => 3, 'latency_ms' => 200, 'created_at' => 'x', 'error_type' => null]],
            'has_more' => false,
        ])], $history);

        $result = $client->usage->requests(10, 'gpt-4o-mini', null, null);

        $this->assertCount(1, $result['requests']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('model=gpt-4o-mini', $query);
    }

    public function testUsageByKey(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'keys' => [['key_id' => 'key-1', 'prefix' => 'ak-', 'request_count' => 10, 'dt_consumed' => 5.0, 'tokens_total' => 100, 'errors' => 0, 'last_used' => 'x']],
            'period_days' => 30,
        ])], $history);

        $result = $client->usage->byKey(30);

        $this->assertSame(30, $result['period_days']);
        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('days=30', $query);
    }

    public function testUsageAnalyticsDaily(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['days' => 7, 'series' => []])], $history);

        $client->usage->analyticsDaily(7);

        $this->assertStringContainsString('days=7', $history[0]['request']->getUri()->getQuery());
    }

    public function testUsageAnalyticsByModel(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['by_model' => []])], $history);

        $client->usage->analyticsByModel(14);

        $this->assertSame('/v1/usage/analytics/by-model', $history[0]['request']->getUri()->getPath());
    }

    public function testUsageAnalyticsByProvider(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['by_provider' => []])], $history);

        $client->usage->analyticsByProvider(14);

        $this->assertSame('/v1/usage/analytics/by-provider', $history[0]['request']->getUri()->getPath());
    }

    public function testUsageAnalyticsTopEndpoints(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['endpoints' => []])], $history);

        $client->usage->analyticsTopEndpoints(30, 5);

        $query = $history[0]['request']->getUri()->getQuery();
        $this->assertStringContainsString('limit=5', $query);
    }

    // ── Referrals ───────────────────────────────────────────────────

    public function testReferralsStatus(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'referral_code' => 'ABC123', 'referral_url' => 'https://aiutils.io/r/ABC123',
            'reward_dt' => 50, 'total_referrals' => 2, 'total_earned_dt' => 100, 'referred_developers' => [],
        ])], $history);

        $result = $client->referrals->status();

        $this->assertSame('ABC123', $result['referral_code']);
    }

    public function testReferralsEnroll(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'status' => 'enrolled', 'referral_code' => 'ABC123', 'referral_url' => 'https://aiutils.io/r/ABC123',
        ])], $history);

        $result = $client->referrals->enroll();

        $this->assertSame('enrolled', $result['status']);
        $this->assertSame('POST', $history[0]['request']->getMethod());
    }

    public function testReferralsClaim(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'status' => 'claimed', 'reward_dt' => 25, 'referral_code' => 'XYZ789',
        ])], $history);

        $result = $client->referrals->claim('XYZ789');

        $this->assertSame('claimed', $result['status']);
        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('XYZ789', $body['referral_code']);
    }

    // ── Errors ──────────────────────────────────────────────────────

    public function testError401AuthenticationException(): void
    {
        $client = $this->makeClient([$this->jsonResponse(401, ['detail' => 'Invalid API key'])]);

        try {
            $client->wallet->balance();
            $this->fail('expected AuthenticationException');
        } catch (AuthenticationException $e) {
            $this->assertSame(401, $e->getStatusCode());
            $this->assertStringContainsString('Invalid API key', $e->getMessage());
        }
    }

    public function testError402InsufficientDTException(): void
    {
        $client = $this->makeClient([$this->jsonResponse(402, ['detail' => 'Insufficient DT balance'])]);

        try {
            $client->chat->create(['model' => 'x', 'messages' => []]);
            $this->fail('expected InsufficientDTException');
        } catch (InsufficientDTException $e) {
            $this->assertSame(402, $e->getStatusCode());
        }
    }

    public function testError403ForbiddenException(): void
    {
        $client = $this->makeClient([$this->jsonResponse(403, ['detail' => 'Scope not permitted'])]);

        try {
            $client->teams->create('x');
            $this->fail('expected ForbiddenException');
        } catch (ForbiddenException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function testError429RateLimitException(): void
    {
        $client = $this->makeClient([$this->jsonResponse(429, ['detail' => 'Too many requests'], ['Retry-After' => '60'])]);

        try {
            $client->models->list();
            $this->fail('expected RateLimitException');
        } catch (RateLimitException $e) {
            $this->assertSame(429, $e->getStatusCode());
            $this->assertSame('60', $e->getRetryAfter());
        }
    }

    public function testError502ProviderException(): void
    {
        $client = $this->makeClient([$this->jsonResponse(502, ['detail' => 'Upstream provider error'])]);

        try {
            $client->images->generate(['model' => 'x', 'prompt' => 'x']);
            $this->fail('expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(502, $e->getStatusCode());
        }
    }

    public function testError503ProviderException(): void
    {
        $client = $this->makeClient([$this->jsonResponse(503, ['detail' => 'Provider unavailable'])]);

        try {
            $client->embeddings->create(['model' => 'x', 'input' => 'x']);
            $this->fail('expected ProviderException');
        } catch (ProviderException $e) {
            $this->assertSame(503, $e->getStatusCode());
        }
    }

    public function testError422GenericApiException(): void
    {
        $client = $this->makeClient([$this->jsonResponse(422, ['detail' => 'Validation failed'])]);

        try {
            $client->billing->checkout('bad-slug');
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->getStatusCode());
            $this->assertNotInstanceOf(AuthenticationException::class, $e);
        }
    }

    public function testErrorMessageFormat(): void
    {
        $client = $this->makeClient([$this->jsonResponse(404, ['detail' => 'not found'])]);

        try {
            $client->generations->get('missing');
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertSame('aiutils: not found (HTTP 404)', $e->getMessage());
        }
    }

    public function testErrorMessageFallsBackToErrorMessageField(): void
    {
        $client = $this->makeClient([new Response(400, ['Content-Type' => 'application/json'], json_encode(['error' => ['message' => 'bad request from envelope']]))]);

        try {
            $client->models->get('bad-model');
            $this->fail('expected ApiException');
        } catch (ApiException $e) {
            $this->assertStringContainsString('bad request from envelope', $e->getMessage());
        }
    }

    // ── SSE Parser ──────────────────────────────────────────────────

    public function testSseParserParsesEvents(): void
    {
        $stream = Utils::streamFor("data: {\"a\":1}\n\ndata: {\"a\":2}\n\ndata: [DONE]\n\n");

        $events = [];
        foreach (SseParser::events($stream) as $event) {
            $events[] = $event;
        }

        $this->assertCount(3, $events);
        $this->assertSame('{"a":1}', $events[0]['data']);
        $this->assertFalse($events[0]['done']);
        $this->assertTrue($events[2]['done']);
        $this->assertNull($events[2]['data']);
    }

    public function testSseParserSkipsCommentsAndBlankLines(): void
    {
        $stream = Utils::streamFor(": this is a comment\n\ndata: {\"a\":1}\n\n\n: another comment\ndata: [DONE]\n\n");

        $events = [];
        foreach (SseParser::events($stream) as $event) {
            $events[] = $event;
        }

        $this->assertCount(2, $events);
        $this->assertSame('{"a":1}', $events[0]['data']);
        $this->assertTrue($events[1]['done']);
    }
}
