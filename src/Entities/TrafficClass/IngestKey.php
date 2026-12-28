<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * A write-only key bound to one website, for a sender of access logs or MCP
 * activity. Only the SHA-256 hash of the full secret is stored; the plaintext
 * secret is shown once at creation.
 */
final readonly class IngestKey
{
    public function __construct(
        public string $id,
        public string $websiteToken,
        public string $name,
        public string $hash,
        public \DateTimeImmutable $createdAt,
        public ?\DateTimeImmutable $expiresAt = null,
    ) {
    }

    public function isExpired(\DateTimeImmutable $now): bool
    {
        return $this->expiresAt !== null && $this->expiresAt <= $now;
    }
}
