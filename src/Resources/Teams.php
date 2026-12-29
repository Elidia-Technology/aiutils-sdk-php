<?php

declare(strict_types=1);

namespace AiUtils\Resources;

use AiUtils\Internal\HttpTransport;

/**
 * Teams API — multi-developer collaboration, membership, and API key
 * assignment.
 */
final class Teams
{
    public function __construct(private readonly HttpTransport $transport)
    {
    }

    /**
     * Creates a new team owned by the calling developer.
     *
     * @return array<string, mixed>
     */
    public function create(string $name): array
    {
        return $this->transport->request('POST', '/v1/teams', ['name' => $name]);
    }

    /**
     * Returns all teams the developer belongs to.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $result = $this->transport->request('GET', '/v1/teams');
        $teams = $result['teams'] ?? [];
        return is_array($teams) ? array_values($teams) : [];
    }

    /**
     * Fetches a single team by ID.
     *
     * @return array<string, mixed>
     */
    public function get(string $teamId): array
    {
        return $this->transport->request('GET', "/v1/teams/{$teamId}");
    }

    /**
     * Adds a developer to a team with the given role (defaults to "member").
     */
    public function addMember(string $teamId, string $developerId, string $role = 'member'): void
    {
        if ($role === '') {
            $role = 'member';
        }
        $this->transport->request('POST', "/v1/teams/{$teamId}/members", [
            'developer_id' => $developerId,
            'role' => $role,
        ]);
    }

    /**
     * Removes a developer from a team.
     */
    public function removeMember(string $teamId, string $developerId): void
    {
        $this->transport->request('DELETE', "/v1/teams/{$teamId}/members/{$developerId}");
    }

    /**
     * Assigns an existing API key to a team.
     */
    public function assignKey(string $keyId, string $teamId): void
    {
        $this->transport->request('POST', '/v1/teams/assign-key', [
            'key_id' => $keyId,
            'team_id' => $teamId,
        ]);
    }

    /**
     * Lists the API keys assigned to a team.
     *
     * @return list<array<string, mixed>>
     */
    public function listKeys(string $teamId): array
    {
        $result = $this->transport->request('GET', "/v1/teams/{$teamId}/keys");
        $keys = $result['keys'] ?? [];
        return is_array($keys) ? array_values($keys) : [];
    }
}
