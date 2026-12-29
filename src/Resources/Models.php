<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Model catalog and pricing estimation API.
 */
final class Models
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Returns available models, optionally filtered and paginated.
     *
     * @param array{category?: string, vendor?: string, search?: string, page?: int, page_size?: int}|null $params
     * @return array<string, mixed>
     */
    public function list(?array $params = null): array
    {
        $query = [];
        if ($params !== null) {
            foreach (['category', 'vendor', 'search'] as $key) {
                if (!empty($params[$key])) {
                    $query[$key] = $params[$key];
                }
            }
            if (!empty($params['page'])) {
                $query['page'] = $params['page'];
            }
            if (!empty($params['page_size'])) {
                $query['page_size'] = $params['page_size'];
            }
        }

        return $this->transport->requestWithQuery('/v1/models', $query);
    }

    /**
     * Returns detailed information, including input/output schema, for
     * a single model.
     *
     * @return array<string, mixed>
     */
    public function get(string $id): array
    {
        return $this->transport->request('GET', "/v1/models/{$id}");
    }

    /**
     * Estimates the DT/USD cost of running a model with the given parameters.
     *
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    public function pricing(string $model, array $parameters = []): array
    {
        return $this->transport->request('POST', '/v1/pricing/estimate', [
            'model' => $model,
            'parameters' => $parameters,
        ]);
    }

    /**
     * Returns the per-unit catalog price card for one model from
     * GET /v1/models/{model_id}/pricing. Unlike `pricing()`, which estimates
     * DT for a specific request, this reads the model's catalog pricing
     * directly and needs no request parameters.
     *
     * @return array<string, mixed>
     */
    public function getPricing(string $modelId): array
    {
        return $this->transport->request('GET', "/v1/models/{$modelId}/pricing");
    }
}
