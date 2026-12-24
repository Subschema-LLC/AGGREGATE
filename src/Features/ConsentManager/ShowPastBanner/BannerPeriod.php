<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\ShowPastBanner;

use App\Entities\ConsentBanner\BannerRecord;

/** One version of a banner and the time it was served, for a list or a page. Times are UTC. */
final class BannerPeriod
{
    private function __construct(
        public readonly int $id,
        public readonly string $siteId,
        /** builtin or standalone. */
        public readonly string $banner,
        public readonly string $label,
        public readonly string $website,
        /** The application release that first served it, or empty when it had none. */
        public readonly string $release,
        public readonly string $fingerprint,
        /** True while the banner was turned off for the website. */
        public readonly bool $isOff,
        public readonly \DateTimeImmutable $from,
        /** When another version replaced it, or null while it is the latest. */
        public readonly ?\DateTimeImmutable $until,
    ) {
    }

    public static function of(BannerRecord $record, ?\DateTimeImmutable $until): self
    {
        return new self(
            $record->id,
            $record->siteId,
            $record->banner->value,
            $record->banner->label(),
            $record->website,
            $record->release,
            $record->fingerprint,
            $record->isOff,
            $record->firstServed,
            $until,
        );
    }

    /** Whether it was served at any time from $start up to, not including, $end. */
    public function overlaps(\DateTimeImmutable $start, \DateTimeImmutable $end): bool
    {
        return $this->from < $end && ($this->until === null || $this->until > $start);
    }
}
