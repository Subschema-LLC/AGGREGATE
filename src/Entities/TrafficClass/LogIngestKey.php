<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * A write-only access-log ingestion key bound to one website. Only the SHA-256
 * hash of the full secret is stored; the plaintext secret is shown once at creation.
 */
final readonly class LogIngestKey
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
