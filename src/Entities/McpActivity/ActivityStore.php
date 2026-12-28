<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/** Contract for storing activity as anonymous events of one website. */
interface ActivityStore
{
    /**
     * Stores a batch once: false when this website already sent this batch ID.
     *
     * @param list<Activity> $activities
     */
    public function saveBatch(
        string $websiteToken,
        string $keyId,
        BatchId $batch,
        array $activities,
        \DateTimeImmutable $now,
    ): bool;

    /**
     * The hour each key last had a batch stored.
     *
     * @return array<string, \DateTimeImmutable> key ID => start of that hour, in UTC
     */
    public function lastReceived(): array;
}
