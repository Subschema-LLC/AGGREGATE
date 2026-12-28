<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Immutable privacy-safe record for one anonymous access-log event.
 * Never carries an IP address, User-Agent, query string, or exact timestamp.
 */
final class LogEventRecord
{
    public function __construct(
        public readonly string $websiteToken,
        public readonly string $eventName,
        public readonly string $path,
        public readonly \DateTimeImmutable $hourStart,
        public readonly string $confidence,
        public readonly ?string $operator = null,
    ) {
    }
}
