<?php

declare(strict_types=1);

namespace App\Features\TrafficClassification\ReceiveLogBatch;

/**
 * HTTP status and JSON body returned by ReceiveLogBatch.
 */
final readonly class LogBatchResponse
{
    /**
     * @param array<string, mixed> $body
     */
    public function __construct(
        public int $status,
        public array $body,
    ) {
    }
}
