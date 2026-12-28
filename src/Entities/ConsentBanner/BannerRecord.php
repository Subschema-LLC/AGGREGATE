<?php

declare(strict_types=1);

namespace App\Entities\ConsentBanner;

/** One line of the history: which version was first served when, without its content. */
final class BannerRecord
{
    public function __construct(
        public readonly int $id,
        public readonly string $siteId,
        public readonly HostedBanner $banner,
        public readonly string $website,
        public readonly string $release,
        public readonly string $fingerprint,
        public readonly bool $isOff,
        /** UTC. */
        public readonly \DateTimeImmutable $firstServed,
    ) {
    }
}
