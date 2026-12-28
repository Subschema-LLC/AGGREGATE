<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/**
 * The random ID a sender gives each batch and repeats when it sends the batch
 * again. Lines carry no time, so two honest batches can hold the same text, and
 * only the ID tells a repeat from new activity.
 */
final readonly class BatchId
{
    private function __construct(public string $value)
    {
    }

    /** Null unless the value is 16 to 64 letters, digits, dashes or underscores. */
    public static function fromHeader(string $value): ?self
    {
        return preg_match('/^[A-Za-z0-9_-]{16,64}$/D', $value) === 1 ? new self($value) : null;
    }
}
