<?php

declare(strict_types=1);

namespace App\Features\McpActivity\ActivityKeys;

use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\ActivityStore;
use App\Entities\TrafficClass\IngestKeyStore;

/**
 * Creates, lists and revokes the write-only keys that websites' MCP servers send
 * activity with, shaping plain values for the command line. The list says when
 * each key was last used, because a server that stopped sending looks like one
 * nobody asks anything.
 */
final class ActivityKeys
{
    /** @param IngestKeyStore $keys the MCP activity keys, not the access-log ones */
    public function __construct(
        private readonly IngestKeyStore $keys,
        private readonly ActivityAccess $access,
        private readonly ActivityStore $store,
    ) {
    }

    /**
     * @return array{
     *     id: string,
     *     website_token: string,
     *     name: string,
     *     secret: string,
     *     expires_at: string|null
     * }
     */
    public function create(
        string $websiteToken,
        string $name,
        \DateTimeImmutable $now,
        ?\DateTimeImmutable $expiresAt = null,
    ): array {
        if (!$this->access->isRegistered($websiteToken)) {
            throw new \InvalidArgumentException('No registered website has this token.');
        }
        $created = $this->keys->create($websiteToken, $name, $now, $expiresAt);
        $key = $created['key'];

        return [
            'id' => $key->id,
            'website_token' => $key->websiteToken,
            'name' => $key->name,
            'secret' => $created['secret'],
            'expires_at' => $key->expiresAt?->format(\DateTimeInterface::ATOM),
        ];
    }

    /**
     * @return list<array{
     *     id: string,
     *     website_token: string,
     *     name: string,
     *     created_at: string,
     *     expires_at: string|null,
     *     expired: bool,
     *     last_received_hour: string|null
     * }>
     */
    public function list(\DateTimeImmutable $now): array
    {
        $keys = $this->keys->list();
        $received = $keys === [] ? [] : $this->store->lastReceived();
        $rows = [];
        foreach ($keys as $key) {
            $last = $received[$key->id] ?? null;
            $rows[] = [
                'id' => $key->id,
                'website_token' => $key->websiteToken,
                'name' => $key->name,
                'created_at' => $key->createdAt->format(\DateTimeInterface::ATOM),
                'expires_at' => $key->expiresAt?->format(\DateTimeInterface::ATOM),
                'expired' => $key->isExpired($now),
                'last_received_hour' => $last?->format(\DateTimeInterface::ATOM),
            ];
        }

        return $rows;
    }

    public function revoke(string $id): bool
    {
        return $this->keys->revoke($id);
    }
}
