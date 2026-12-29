<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Webhook configuration and delivery history API.
 */
final class Webhooks
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Fetches the current webhook configuration.
     *
     * @return array<string, mixed>
     */
    public function getConfig(): array
    {
        return $this->transport->request('GET', '/v1/webhooks/config');
    }

    /**
     * Creates or replaces the webhook configuration.
     *
     * @param array{url: string, events?: list<string>, secret?: string} $config
     * @return array<string, mixed>
     */
    public function setConfig(array $config): array
    {
        return $this->transport->request('POST', '/v1/webhooks/config', $config);
    }

    /**
     * Removes the webhook configuration.
     */
    public function deleteConfig(): void
    {
        $this->transport->request('DELETE', '/v1/webhooks/config');
    }

    /**
     * Returns a single page of webhook deliveries.
     *
     * @return array<string, mixed>
     */
    public function listDeliveries(?int $limit = null, ?string $after = null): array
    {
        return $this->transport->requestWithQuery('/v1/webhooks/deliveries', [
            'limit' => $limit,
            'after' => $after,
        ]);
    }

    /**
     * Walks every page of webhook deliveries using the last delivery's
     * `created_at` as the pagination cursor, returning the full
     * accumulated list with `has_more` set to false.
     *
     * @return array{deliveries: list<array<string, mixed>>, has_more: bool}
     */
    public function listDeliveriesAutoPaginate(?int $limit = null): array
    {
        $all = [];
        $after = null;

        while (true) {
            $page = $this->listDeliveries($limit, $after);
            $deliveries = $page['deliveries'] ?? [];
            if (!is_array($deliveries) || count($deliveries) === 0) {
                break;
            }

            $all = array_merge($all, $deliveries);

            if (empty($page['has_more'])) {
                break;
            }

            $last = $deliveries[array_key_last($deliveries)];
            $after = $last['created_at'] ?? null;
            if ($after === null) {
                break;
            }
        }

        return ['deliveries' => $all, 'has_more' => false];
    }
}
