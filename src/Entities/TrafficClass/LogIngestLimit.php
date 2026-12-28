<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Limits how many batches one log ingestion key can push, so a leaked key
 * cannot fill the database faster than an administrator can revoke it.
 */
interface LogIngestLimit
{
    /**
     * Counts one batch for this key. Returns 0 when it may go on, or the
     * seconds to wait when the key is over its limit.
     */
    public function secondsToWait(string $keyId): int;
}
