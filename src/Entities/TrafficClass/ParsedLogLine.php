<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * One parsed access log entry, held only in memory while filtering and
 * classifying. The address and User-Agent are discarded immediately after
 * classification and never written or returned in a summary. A null User-Agent
 * means the log format has no such field, so nothing can be said about who
 * made the request; an empty one means the request sent none.
 */
final class ParsedLogLine
{
    public function __construct(
        public readonly string $method,
        public readonly string $target,
        public readonly int $status,
        public readonly ?string $userAgent,
        public readonly string $ip,
        public readonly ?string $host = null,
        public readonly ?string $timestamp = null,
    ) {
    }
}
