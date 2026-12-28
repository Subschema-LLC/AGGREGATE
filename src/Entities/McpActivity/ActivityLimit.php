<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/**
 * Contract limiting how many batches one key can send, so a leaked key cannot
 * fill the database faster than an administrator can revoke it.
 */
interface ActivityLimit
{
    /** Counts one batch for this key: 0 when it may go on, or the seconds to wait. */
    public function secondsToWait(string $keyId): int;
}
