<?php

declare(strict_types=1);

namespace App\Integrations\McpActivity;

use App\Entities\McpActivity\ActivityLimit;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** The mcp_activity rate limiter in config/packages/framework.yaml, per key. */
final class FrameworkActivityLimit implements ActivityLimit
{
    public function __construct(
        #[Target('mcp_activity')]
        private readonly RateLimiterFactoryInterface $limiter,
    ) {
    }

    public function secondsToWait(string $keyId): int
    {
        $limit = $this->limiter->create('key-'.$keyId)->consume();

        return $limit->isAccepted()
            ? 0
            : max(1, $limit->getRetryAfter()->getTimestamp() - time());
    }
}
