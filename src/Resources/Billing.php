<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * DT top-up packs, checkout, and invoicing API.
 */
final class Billing
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Returns the available DT top-up packs.
     *
     * @return list<array<string, mixed>>
     */
    public function listPacks(): array
    {
        $result = $this->transport->request('GET', '/v1/billing/packs');
        $packs = $result['packs'] ?? [];
        return is_array($packs) ? array_values($packs) : [];
    }

    /**
     * Starts a checkout session for the given pack.
     *
     * @return array<string, mixed>
     */
    public function checkout(string $packSlug): array
    {
        return $this->transport->request('POST', '/v1/billing/checkout', [
            'pack_slug' => $packSlug,
        ]);
    }

    /**
     * Downloads the PDF invoice for a transaction, returned as a raw
     * (binary) string.
     */
    public function getInvoice(string $transactionId): string
    {
        return $this->transport->requestRaw('GET', "/v1/billing/invoice/{$transactionId}");
    }

    /**
     * Re-verifies the caller's recent pending checkout orders (last 7 days).
     *
     * Recovers a payment whose modal callback never ran or whose gateway
     * webhook was lost. Idempotent and safe to call when the Billing page
     * loads. Returns how many orders were checked, which ones completed and
     * how much DT was credited.
     *
     * @return array{checked: int, completed: list<string>, dt_credited: int}
     */
    public function reconcileCheckout(): array
    {
        // The gateway expects a JSON object body; an empty array would
        // serialize to `[]` and be rejected, so send `{}` instead.
        return $this->transport->request('POST', '/v1/billing/checkout/reconcile', new \stdClass());
    }
}
