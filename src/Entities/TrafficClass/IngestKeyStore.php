<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Contract for storing and verifying write-only per-website ingestion keys.
 * Each kind of sender has a store of its own, so a key for one is never
 * accepted for another.
 */
interface IngestKeyStore
{
    /**
     * @return array<string, IngestKey>
     */
    public function list(): array;

    public function find(string $id): ?IngestKey;

    /**
     * Returns the key when the secret is valid, known, and not expired; null otherwise.
     */
    public function authenticate(
        #[\SensitiveParameter] string $presented,
        \DateTimeImmutable $now,
    ): ?IngestKey;

    /**
     * Creates a new key for one website and returns both the stored record and
     * the one-time plaintext secret.
     *
     * @return array{key: IngestKey, secret: string}
     */
    public function create(
        string $websiteToken,
        string $name,
        \DateTimeImmutable $now,
        ?\DateTimeImmutable $expiresAt = null,
    ): array;

    /**
     * Removes a key by ID. Returns true when a key was revoked.
     */
    public function revoke(string $id): bool;
}
