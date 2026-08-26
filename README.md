# AiUtils PHP SDK

> **Build v1.0.0** — download `aiutils-php-1.0.0.zip` from the [GitHub Release](https://github.com/Elidia-Technology/aiutils-sdk-php/releases/tag/v1.0.0). Registry publishing (Packagist) is planned for a later stage.


PHP client for the [AiUtils Developer API](https://developer.aiutils.io). Uses [Guzzle](https://docs.guzzlephp.org/) for HTTP.

## Install

```bash
composer require aiutils/sdk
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

## License

MIT
