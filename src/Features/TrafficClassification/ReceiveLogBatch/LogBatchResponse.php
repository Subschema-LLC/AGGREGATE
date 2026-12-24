<?php

declare(strict_types=1);

namespace App\Features\TrafficClassification\ReceiveLogBatch;

/**
 * HTTP status, JSON body and headers returned by ReceiveLogBatch.
 */
final readonly class LogBatchResponse
{
    /**
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    public function __construct(
        public int $status,
        public array $body,
        public array $headers = [],
    ) {
    }
}
