<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Quantum computing API — backend catalogue, circuits, QUBO annealing.
 *
 * Wraps the DC API quantum surface:
 *
 *     GET  /v1/quantum/backends
 *     POST /v1/quantum/circuits
 *     GET  /v1/quantum/circuits/{job_id}
 *     POST /v1/quantum/anneal
 */
final class Quantum
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Lists quantum backends with real availability and billing model.
     *
     * Each entry carries `is_available` and a `cost_model` (`local` is free;
     * `pennylane` / `braket` are paid per shot).
     *
     * @return array<string, mixed>
     */
    public function backends(): array
    {
        return $this->transport->request('GET', '/v1/quantum/backends');
    }

    /**
     * Runs a portable circuit on the chosen backend.
     *
     * Each gate is `{"type": "h", "targets": [0]}`. Allowed types: `h`, `x`,
     * `rx`, `ry`, `rz`, `cx`, `zz` — `rx`/`ry`/`rz`/`zz` take an `angle`;
     * `cx`/`zz` take two targets `[control, target]`. Qubit 0 is the rightmost
     * bit of a counts key (`"01"` = qubit 0 = 1).
     *
     * @param array{backend?: string, num_qubits: int, gates: array<int, array{type: string, targets: list<int>, angle?: float}>, measurements?: list<int>, shots?: int, seed?: int} $params
     * @return array<string, mixed>
     */
    public function submitCircuit(array $params): array
    {
        return $this->transport->request('POST', '/v1/quantum/circuits', [
            'backend' => $params['backend'] ?? 'local',
            'num_qubits' => $params['num_qubits'],
            'gates' => $params['gates'],
            'measurements' => $params['measurements'] ?? [],
            'shots' => $params['shots'] ?? 1024,
            'seed' => $params['seed'] ?? 0,
        ]);
    }

    /**
     * Fetches a submitted circuit job (status, counts, dt_consumed).
     *
     * @return array<string, mixed>
     */
    public function getCircuit(string $id): array
    {
        return $this->transport->request('GET', "/v1/quantum/circuits/{$id}");
    }

    /**
     * Solves a QUBO (min x^T Q x) on the QAOA engine.
     *
     * `anneal` runs the local QAOA engine only — a non-`local` backend is
     * rejected with 422.
     *
     * @param array{backend?: string, qubo: array<int, array<int, float>>, p?: int, top_k?: int} $params
     * @return array<string, mixed>
     */
    public function anneal(array $params): array
    {
        return $this->transport->request('POST', '/v1/quantum/anneal', [
            'backend' => $params['backend'] ?? 'local',
            'qubo' => $params['qubo'],
            'p' => $params['p'] ?? 1,
            'top_k' => $params['top_k'] ?? 1,
        ]);
    }
}
