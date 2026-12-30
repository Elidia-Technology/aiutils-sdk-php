# AiUtils PHP SDK

PHP client for the [AiUtils Developer API](https://developer.aiutils.io). Uses [Guzzle](https://docs.guzzlephp.org/) for HTTP.

## Install

> The package is not published to Packagist yet — install from the GitHub source.

```bash
composer config repositories.aiutils-sdk vcs https://github.com/Elidia-Technology/aiutils-sdk-php
composer require aiutils/sdk:dev-main
```

Requires PHP 8.1+.

## Quick Start

```php
use AiUtils\AiUtils;

$client = new AiUtils('ak-dev-YOUR_KEY');

$response = $client->chat->create([
    'model'    => 'gpt-4o',
    'messages' => [['role' => 'user', 'content' => 'Hello!']],
]);

echo $response['choices'][0]['message']['content'];
```

## Configuration

```php
use AiUtils\AiUtils;
use AiUtils\AiUtilsOptions;

$client = new AiUtils('ak-dev-YOUR_KEY', new AiUtilsOptions(
    baseUrl:    'https://custom-gateway.example.com',
    timeout:    120.0,
    maxRetries: 3,
));
```

## Namespaces

| Namespace       | Methods |
|-----------------|---------|
| `chat`          | `create`, `stream` |
| `images`        | `generate` |
| `embeddings`    | `create` |
| `generations`   | `create`, `get`, `stream` |
| `models`        | `list`, `get`, `pricing` |
| `wallet`        | `balance`, `transactions`, `setAlertThreshold`, `estimateCost` |
| `billing`       | `listPacks`, `checkout`, `getInvoice` |
| `webhooks`      | `getConfig`, `setConfig`, `deleteConfig`, `listDeliveries` |
| `files`         | `upload`, `list` |
| `tools`         | `genres`, `execute` |
| `batch`         | `create`, `status` |
| `teams`         | `create`, `list`, `get`, `addMember`, `removeMember`, `assignKey`, `listKeys` |
| `usage`         | `requests`, `byKey`, `analyticsDaily`, `analyticsByModel`, `analyticsByProvider`, `analyticsTopEndpoints` |
| `referrals`     | `status`, `enroll`, `claim` |
| `quantum`       | `backends`, `submitCircuit`, `getCircuit`, `anneal` |

## Streaming

### Chat

```php
foreach ($client->chat->stream([
    'model'    => 'gpt-4o',
    'messages' => [['role' => 'user', 'content' => 'Tell me a story']],
]) as $chunk) {
    echo $chunk['choices'][0]['delta']['content'] ?? '';
}
```

### Generations

```php
foreach ($client->generations->stream('gen-abc123') as $event) {
    echo "Status: {$event['status']}\n";
}
```

## Error Handling

All API errors are typed:

```php
use AiUtils\Exceptions\AuthenticationException;
use AiUtils\Exceptions\InsufficientDTException;
use AiUtils\Exceptions\ForbiddenException;
use AiUtils\Exceptions\RateLimitException;
use AiUtils\Exceptions\ProviderException;
use AiUtils\Exceptions\ApiException;

try {
    $response = $client->chat->create($params);
} catch (AuthenticationException $e)  { /* 401 — invalid or expired API key */ }
  catch (InsufficientDTException $e)  { /* 402 — not enough DT balance */ }
  catch (ForbiddenException $e)       { /* 403 — missing required scope */ }
  catch (RateLimitException $e)       { /* 429 — rate limited; $e->retryAfter has the wait */ }
  catch (ProviderException $e)        { /* 502/503 — upstream provider issue */ }
  catch (ApiException $e)             { /* other 4xx/5xx; $e->statusCode, $e->getMessage() */ }
```

Auto-retry on 429 and 5xx with exponential backoff is built in (default 2 retries). Respects the `Retry-After` header.

## Auto-Pagination

Wallet transactions and webhook deliveries support auto-pagination:

```php
$allTxns = $client->wallet->transactions(autoPaginate: true);
// $allTxns['transactions'] contains ALL pages accumulated
```

## Quantum

Run quantum circuits and QUBO annealing on the DC API quantum surface.

```php
// List backends with real availability + billing model
$backends = $client->quantum->backends();
foreach ($backends['backends'] as $b) {
    echo $b['name'] . ': available=' . ($b['is_available'] ? 'true' : 'false')
        . ', billing=' . $b['cost_model']['billing'] . "\n";
}

// Submit a circuit on a backend (default "local")
$job = $client->quantum->submitCircuit([
    'backend'    => 'local',
    'num_qubits' => 2,
    'gates'      => [
        ['type' => 'h', 'targets' => [0]],
        ['type' => 'cx', 'targets' => [0, 1]],
    ],
    'shots'      => 1024,
]);
echo $job['job_id']; // "job_abc123"

// Fetch the result (status, counts, dt_consumed)
$result = $client->quantum->getCircuit($job['job_id']);
echo $result['status'];     // "completed"
print_r($result['result']); // counts keyed by bitstring

// Solve a QUBO on the local QAOA engine
$solution = $client->quantum->anneal([
    'qubo'   => [[-1, 2], [2, -1]],
    'p'      => 1,
    'top_k'  => 1,
]);
```

Gate shape is `{ "type": "<gate>", "targets": [<qubit>, ...] }`. Allowed types: `h`, `x`, `rx`,
`ry`, `rz`, `cx`, `zz` — `rx`/`ry`/`rz`/`zz` also carry an `angle`; `cx`/`zz` take two targets
`[control, target]`. Qubit 0 is the rightmost bit of a counts key.

### Endpoints

| Method | Path | Description |
|--------|------|-------------|
| GET | `/v1/quantum/backends` | List backends with availability + billing model |
| POST | `/v1/quantum/circuits` | Submit a circuit |
| GET | `/v1/quantum/circuits/{job_id}` | Fetch a circuit job (status, counts, `dt_consumed`) |
| POST | `/v1/quantum/anneal` | Solve a QUBO on the local QAOA engine |

`local` is free; `pennylane` and `braket` are paid per shot. `braket` is unavailable until AWS
credentials are configured. A malformed gate returns HTTP 422; an unavailable backend returns 503.

## License

MIT
