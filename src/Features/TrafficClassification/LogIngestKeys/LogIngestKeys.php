<?php

declare(strict_types=1);

namespace App\Features\TrafficClassification\LogIngestKeys;

use App\Entities\TrafficClass\LogIngestionAccess;
use App\Entities\TrafficClass\LogIngestKeyStore;

/**
 * Coordinates creating, listing, and revoking write-only per-website HTTPS
 * log ingestion keys, shaping plain values for CLI delivery.
 */
final class LogIngestKeys
{
    public function __construct(
        private readonly LogIngestKeyStore $store,
        private readonly LogIngestionAccess $access,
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
        $created = $this->store->create($websiteToken, $name, $now, $expiresAt);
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
     *     expired: bool
     * }>
     */
    public function list(\DateTimeImmutable $now): array
    {
        $rows = [];
        foreach ($this->store->list() as $key) {
            $rows[] = [
                'id' => $key->id,
                'website_token' => $key->websiteToken,
                'name' => $key->name,
                'created_at' => $key->createdAt->format(\DateTimeInterface::ATOM),
                'expires_at' => $key->expiresAt?->format(\DateTimeInterface::ATOM),
                'expired' => $key->isExpired($now),
            ];
        }

        return $rows;
    }

    public function revoke(string $id): bool
    {
        return $this->store->revoke($id);
    }
}
