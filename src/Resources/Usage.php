<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Usage and analytics API — request-level logs and aggregate
 * analytics by day, model, provider, and endpoint.
 */
final class Usage
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Returns a page of individual API request log entries.
     *
     * @return array<string, mixed>
     */
    public function requests(
        ?int $limit = null,
        ?string $model = null,
        ?string $status = null,
        ?string $after = null,
    ): array {
        return $this->transport->requestWithQuery('/v1/usage/requests', [
            'limit' => $limit,
            'model' => $model,
            'status' => $status,
            'after' => $after,
        ]);
    }

    /**
     * Returns per-key usage totals over the given number of days (default 30).
     *
     * @return array<string, mixed>
     */
    public function byKey(int $days = 30): array
    {
        if ($days <= 0) {
            $days = 30;
        }
        return $this->transport->requestWithQuery('/v1/usage/by-key', ['days' => $days]);
    }

    /**
     * Returns daily usage analytics over the given number of days (default 30).
     *
     * @return array<string, mixed>
     */
    public function analyticsDaily(int $days = 30): array
    {
        if ($days <= 0) {
            $days = 30;
        }
        return $this->transport->requestWithQuery('/v1/usage/analytics/daily', ['days' => $days]);
    }

    /**
     * Returns usage analytics grouped by model over the given number of days (default 30).
     *
     * @return array<string, mixed>
     */
    public function analyticsByModel(int $days = 30): array
    {
        if ($days <= 0) {
            $days = 30;
        }
        return $this->transport->requestWithQuery('/v1/usage/analytics/by-model', ['days' => $days]);
    }

    /**
     * Returns usage analytics grouped by provider over the given number of days (default 30).
     *
     * @return array<string, mixed>
     */
    public function analyticsByProvider(int $days = 30): array
    {
        if ($days <= 0) {
            $days = 30;
        }
        return $this->transport->requestWithQuery('/v1/usage/analytics/by-provider', ['days' => $days]);
    }

    /**
     * Returns the top endpoints by usage over the given number of days
     * (default 30, limit default 10).
     *
     * @return array<string, mixed>
     */
    public function analyticsTopEndpoints(int $days = 30, int $limit = 10): array
    {
        if ($days <= 0) {
            $days = 30;
        }
        if ($limit <= 0) {
            $limit = 10;
        }
        return $this->transport->requestWithQuery('/v1/usage/analytics/top-endpoints', [
            'days' => $days,
            'limit' => $limit,
        ]);
    }
}
