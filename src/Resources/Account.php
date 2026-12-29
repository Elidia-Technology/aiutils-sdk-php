<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Account identity and notification API — who the API key belongs to.
 */
final class Account
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Returns the account behind this API key: `id`, `display_name`,
     * `avatar_url`, account type and status. Both `display_name` and
     * `avatar_url` are nullable and are unset on most accounts today;
     * `id` is always present.
     *
     * @return array<string, mixed>
     */
    public function me(): array
    {
        return $this->transport->request('GET', '/v1/account');
    }

    /**
     * Returns the signed-in user's profile as the portal knows them:
     * `full_name`, `email`, `phone`, `avatar_url`, `bio`, location and
     * `profile_synced_at`. Every field is nullable.
     *
     * @return array<string, mixed>
     */
    public function profile(): array
    {
        return $this->transport->request('GET', '/v1/account/profile');
    }

    /**
     * Returns this account's audit trail, newest first — keys created and
     * revoked, vault subscriptions and tier changes, file deletions. Only
     * state changes are recorded; reads are not.
     *
     * @return list<array<string, mixed>>
     */
    public function audit(?string $resourceType = null, ?string $action = null, int $limit = 100): array
    {
        $result = $this->transport->requestWithQuery('/v1/audit', [
            'limit' => $limit,
            'resource_type' => $resourceType,
            'action' => $action,
        ]);

        return $result['entries'] ?? [];
    }

    /**
     * Returns this account's notifications, newest first. Response carries
     * `count`, `unread` and `items`; `unread` lets a client show a badge
     * without a second round-trip.
     *
     * @return array<string, mixed>
     */
    public function notifications(bool $unreadOnly = false, int $limit = 50): array
    {
        return $this->transport->requestWithQuery('/v1/notifications', [
            'limit' => $limit,
            'unread_only' => $unreadOnly ? 'true' : null,
        ]);
    }

    /**
     * Marks one notification read, or all of them when no id is given.
     * Returns how many rows changed.
     */
    public function markNotificationsRead(?string $notificationId = null): int
    {
        // The gateway expects a JSON object body; an empty array would
        // serialize to `[]` and be rejected, so send `{}` instead.
        $body = $notificationId === null ? new \stdClass() : ['notification_id' => $notificationId];
        $result = $this->transport->request('POST', '/v1/notifications/read', $body);

        return (int) ($result['marked'] ?? 0);
    }

    /**
     * A human-readable label for the signed-in account: the display name
     * when one is set, otherwise a short form of the account id.
     */
    public function displayLabel(): string
    {
        $account = $this->me();

        $name = trim((string) ($account['display_name'] ?? ''));
        if ($name !== '') {
            return $name;
        }

        $identifier = (string) ($account['id'] ?? '');
        return $identifier !== '' ? 'Account ' . substr($identifier, 0, 8) : 'Account';
    }
}
