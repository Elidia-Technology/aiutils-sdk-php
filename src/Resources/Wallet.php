<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * DT wallet balance, transaction history, and alerting API.
 */
final class Wallet
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Returns the current wallet balance.
     *
     * @return array<string, mixed>
     */
    public function balance(): array
    {
        return $this->transport->request('GET', '/v1/wallet/balance');
    }

    /**
     * Returns a single page of wallet transaction history.
     *
     * @return array<string, mixed>
     */
    public function transactions(?int $limit = null, ?string $after = null): array
    {
        return $this->transport->requestWithQuery('/v1/wallet/transactions', [
            'limit' => $limit,
            'after' => $after,
        ]);
    }

    /**
     * Walks every page of wallet transaction history using the last
     * transaction's `created_at` as the pagination cursor, returning
     * the full accumulated list with `has_more` set to false.
     *
     * @return array{transactions: list<array<string, mixed>>, has_more: bool}
     */
    public function transactionsAutoPaginate(?int $limit = null): array
    {
        $all = [];
        $after = null;

        while (true) {
            $page = $this->transactions($limit, $after);
            $transactions = $page['transactions'] ?? [];
            if (!is_array($transactions) || count($transactions) === 0) {
                break;
            }

            $all = array_merge($all, $transactions);

            if (empty($page['has_more'])) {
                break;
            }

            $last = $transactions[array_key_last($transactions)];
            $after = $last['created_at'] ?? null;
            if ($after === null) {
                break;
            }
        }

        return ['transactions' => $all, 'has_more' => false];
    }

    /**
     * Configures the low-balance alert threshold in DT.
     */
    public function setAlertThreshold(int $thresholdDT): void
    {
        $this->transport->request('POST', '/v1/wallet/alert-threshold', [
            'threshold_dt' => $thresholdDT,
        ]);
    }

    /**
     * Estimates the DT/USD cost of running a model with the given parameters.
     *
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    public function estimateCost(string $model, array $parameters = []): array
    {
        return $this->transport->request('POST', '/v1/pricing/estimate', [
            'model' => $model,
            'parameters' => $parameters,
        ]);
    }
}
