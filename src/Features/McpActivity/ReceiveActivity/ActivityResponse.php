<?php

declare(strict_types=1);

namespace App\Features\McpActivity\ReceiveActivity;

/** HTTP status, JSON body and headers returned by ReceiveActivity. */
final readonly class ActivityResponse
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

    public static function refused(int $status, string $error): self
    {
        return new self($status, ['error' => $error]);
    }
}
