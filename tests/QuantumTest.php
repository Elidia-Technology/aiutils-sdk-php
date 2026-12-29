<?php

declare(strict_types=1);

namespace AiUtils\Tests;

use AiUtils\AiUtils;
use AiUtils\AiUtilsOptions;
use AiUtils\Exceptions\ApiException;
use AiUtils\Exceptions\ProviderException;
use AiUtils\Resources\Quantum;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class QuantumTest extends TestCase
{
    /**
     * Builds an AiUtils client backed by a Guzzle MockHandler queue.
     *
     * @param list<Response|\Throwable> $queue
     * @param list<array{request: \Psr7\Message\RequestInterface, response: mixed}>|null $history
     */
    private function makeClient(array $queue, ?array &$history = null): AiUtils
    {
        $history = [];
        $mock = new MockHandler($queue);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($history));
        $httpClient = new Client(['handler' => $stack]);

        return new AiUtils('ak-dev-test', new AiUtilsOptions(
            maxRetries: 0,
            httpClient: $httpClient,
        ));
    }

    private function jsonResponse(int $status, array $data): Response
    {
        return new Response(
            $status,
            ['Content-Type' => 'application/json'],
            json_encode($data, JSON_THROW_ON_ERROR),
        );
    }

    public function testClientExposesQuantumNamespace(): void
    {
        $client = new AiUtils('ak-dev-test');
        $this->assertInstanceOf(Quantum::class, $client->quantum);
    }

    public function testBackendsParse(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'backends' => [
                ['name' => 'local', 'label' => 'Local Simulator', 'type' => 'local', 'is_available' => true, 'cost_model' => ['billing' => 'free', 'description' => 'Local']],
                ['name' => 'braket', 'label' => 'AWS Braket', 'type' => 'qpu', 'is_available' => true, 'cost_model' => ['billing' => 'paid', 'description' => 'Paid']],
            ],
            'count' => 2,
        ])], $history);

        $result = $client->quantum->backends();

        $this->assertCount(2, $result['backends']);
        $this->assertSame('local', $result['backends'][0]['name']);
        $this->assertSame('free', $result['backends'][0]['cost_model']['billing']);
        $this->assertSame('GET', $history[0]['request']->getMethod());
        $this->assertSame('/v1/quantum/backends', $history[0]['request']->getUri()->getPath());
    }

    public function testSubmitCircuitPathAndBody(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'job_id' => 'q-1', 'status' => 'completed', 'backend' => 'local',
            'dt_reserved' => 0.0, 'dt_consumed' => 0.0,
            'result' => ['counts' => ['00' => 512, '11' => 512]],
        ])], $history);

        $result = $client->quantum->submitCircuit([
            'backend' => 'local',
            'num_qubits' => 2,
            'gates' => [
                ['type' => 'h', 'targets' => [0]],
                ['type' => 'cx', 'targets' => [0, 1]],
            ],
            'measurements' => [],
            'shots' => 1024,
            'seed' => 0,
        ]);

        $this->assertSame('q-1', $result['job_id']);
        $this->assertSame(['00' => 512, '11' => 512], $result['result']['counts']);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/v1/quantum/circuits', $history[0]['request']->getUri()->getPath());

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('local', $body['backend']);
        $this->assertSame(2, $body['num_qubits']);
        $this->assertSame('h', $body['gates'][0]['type']);
        $this->assertSame([0], $body['gates'][0]['targets']);
        $this->assertSame([0, 1], $body['gates'][1]['targets']);
        $this->assertSame([], $body['measurements']);
        $this->assertSame(1024, $body['shots']);
        $this->assertSame(0, $body['seed']);
    }

    public function testSubmitCircuitDefaults(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, ['job_id' => 'q-2', 'status' => 'queued'])], $history);

        $client->quantum->submitCircuit([
            'num_qubits' => 1,
            'gates' => [['type' => 'x', 'targets' => [0]]],
        ]);

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('local', $body['backend']);
        $this->assertSame([], $body['measurements']);
        $this->assertSame(1024, $body['shots']);
        $this->assertSame(0, $body['seed']);
    }

    public function testGetCircuit(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'id' => 'q-1', 'backend_id' => 'local', 'problem_type' => 'circuit', 'status' => 'completed',
            'shots' => 1024, 'dt_reserved' => 0.0, 'dt_consumed' => 0.0,
            'result' => ['counts' => ['00' => 512, '11' => 512]],
            'error_code' => null, 'created_at' => '2026-01-01T00:00:00Z', 'completed_at' => '2026-01-01T00:00:01Z',
        ])], $history);

        $result = $client->quantum->getCircuit('q-1');

        $this->assertSame('q-1', $result['id']);
        $this->assertSame('completed', $result['status']);
        $this->assertSame('/v1/quantum/circuits/q-1', $history[0]['request']->getUri()->getPath());
    }

    public function testAnneal(): void
    {
        $client = $this->makeClient([$this->jsonResponse(200, [
            'job_id' => 'a-1', 'status' => 'completed', 'backend' => 'local',
            'dt_reserved' => 0.0, 'dt_consumed' => 0.0,
            'result' => ['counts' => ['00' => 1024]],
        ])], $history);

        $result = $client->quantum->anneal([
            'backend' => 'local',
            'qubo' => [[-1, 2], [2, -1]],
            'p' => 1,
            'top_k' => 1,
        ]);

        $this->assertSame('a-1', $result['job_id']);
        $this->assertSame('POST', $history[0]['request']->getMethod());
        $this->assertSame('/v1/quantum/anneal', $history[0]['request']->getUri()->getPath());

        $body = json_decode((string) $history[0]['request']->getBody(), true);
        $this->assertSame('local', $body['backend']);
        $this->assertSame([[-1, 2], [2, -1]], $body['qubo']);
        $this->assertSame(1, $body['p']);
        $this->assertSame(1, $body['top_k']);
    }

    public function testMalformedGate422Surfaces(): void
    {
        $client = $this->makeClient([$this->jsonResponse(422, ['error' => ['code' => 'invalid_parameters']])]);

        $this->expectException(ApiException::class);
        $this->expectExceptionCode(422);

        $client->quantum->submitCircuit([
            'num_qubits' => 2,
            'gates' => [['type' => 'not-a-gate', 'targets' => [0]]],
        ]);
    }

    public function testUnavailableBackend503Surfaces(): void
    {
        $client = $this->makeClient([$this->jsonResponse(503, ['error' => ['code' => 'backend_unavailable']])]);

        $this->expectException(ProviderException::class);
        $this->expectExceptionCode(503);

        $client->quantum->submitCircuit([
            'backend' => 'braket',
            'num_qubits' => 2,
            'gates' => [['type' => 'h', 'targets' => [0]]],
        ]);
    }
}
