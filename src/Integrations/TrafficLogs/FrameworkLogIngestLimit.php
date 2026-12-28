<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\LogIngestLimit;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/** The log_ingestion rate limiter in config/packages/framework.yaml, per key. */
final class FrameworkLogIngestLimit implements LogIngestLimit
{
    public function __construct(
        #[Target('log_ingestion')]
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
