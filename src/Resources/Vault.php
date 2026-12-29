<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Vault subscription — the paid tier of file storage.
 *
 * Uploading and downloading files is free, and files are deleted 10 days after
 * upload. A vault changes both halves of that: files in it are encrypted under
 * the account's own key and are never deleted automatically. Cancelling never
 * deletes anything — the vault stays active until the period already paid for
 * ends, then becomes read-only.
 */
final class Vault
{
    /** Mirrors the server's tier constraint so a typo fails before a round trip. */
    private const VALID_TIERS = ['vault_15', 'vault_50', 'vault_500'];

    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * The purchasable tiers, their capacities and prices.
     *
     * @return list<array<string, mixed>>
     */
    public function tiers(): array
    {
        $result = $this->transport->request('GET', '/v1/vault/tiers');

        return $result['tiers'] ?? [];
    }

    /**
     * This account's vault, or null when there is no subscription. The vault
     * record carries `bytes_used` and `bytes_available`, which is what to
     * check before a large upload.
     *
     * @return array<string, mixed>|null
     */
    public function get(): ?array
    {
        $result = $this->transport->request('GET', '/v1/vault');

        return $result['vault'] ?? null;
    }

    /**
     * Starts a vault subscription, or reactivates a read-only one. Charges the
     * tier's monthly DT immediately and grants capacity for 30 days.
     *
     * @throws \InvalidArgumentException on an unknown tier.
     * @return array<string, mixed>
     */
    public function subscribe(string $tier): array
    {
        $this->validateTier($tier);

        return $this->transport->request('POST', '/v1/vault', ['tier' => $tier]);
    }

    /**
     * Moves to a different tier. An upgrade is charged only the difference for
     * the days remaining; a downgrade takes the lower price at the next
     * renewal and is refused when the smaller tier could not hold what is
     * already stored.
     *
     * @throws \InvalidArgumentException on an unknown tier.
     * @return array<string, mixed>
     */
    public function changeTier(string $tier): array
    {
        $this->validateTier($tier);

        return $this->transport->request('PATCH', '/v1/vault', ['tier' => $tier]);
    }

    /**
     * Stops the subscription renewing. Deletes nothing — files remain readable
     * and downloadable until the paid period ends.
     */
    public function cancel(): void
    {
        $this->transport->request('DELETE', '/v1/vault');
    }

    /**
     * Undoes a cancellation that has not taken effect yet.
     *
     * @return array<string, mixed>
     */
    public function resume(): array
    {
        return $this->transport->request('POST', '/v1/vault/resume');
    }

    /**
     * The billing audit trail — every DT movement against this vault.
     *
     * @return list<array<string, mixed>>
     */
    public function charges(int $limit = 50): array
    {
        $result = $this->transport->requestWithQuery('/v1/vault/charges', [
            'limit' => $limit,
        ]);

        return $result['charges'] ?? [];
    }

    private function validateTier(string $tier): void
    {
        if (!in_array($tier, self::VALID_TIERS, true)) {
            throw new \InvalidArgumentException(
                'vault: tier must be one of ' . implode(', ', self::VALID_TIERS) . "; got {$tier}"
            );
        }
    }
}
