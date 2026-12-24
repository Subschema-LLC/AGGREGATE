<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Contract for deduplicated atomic storage of imported access-log batches.
 */
interface LogBatchStore
{
    /**
     * Computes a secret-keyed fingerprint from the website token and raw
     * uncompressed batch text so short batches cannot be brute-forced.
     */
    public function fingerprint(string $websiteToken, string $rawBatch): string;

    /**
     * Records the batch fingerprint and inserts all event rows in one
     * transaction. Returns true when saved, or false when the batch was
     * already recorded.
     *
     * @param list<LogEventRecord> $events
     */
    public function saveBatch(
        string $websiteToken,
        string $fingerprint,
        array $events,
        \DateTimeImmutable $now,
    ): bool;

    /**
     * Number of days batch records are retained (used as the age limit for
     * incoming log lines so purged batches cannot be re-imported).
     */
    public function retentionDays(): int;
}
