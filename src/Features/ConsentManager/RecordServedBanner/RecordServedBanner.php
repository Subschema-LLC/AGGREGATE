<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\RecordServedBanner;

use App\Entities\ConsentBanner\BannerHistory;
use App\Entities\ConsentBanner\HostedBanner;
use App\Entities\ConsentBanner\ServedBanners;

/**
 * A visitor's browser was given a website's consent banner: adds a dated copy
 * to the history when it differs from the last one. Because it looks at what
 * is served and not at who saved it, a dashboard save, a command, a hand edit
 * of the YAML and an application update that changes the default wording are
 * all noticed the same way.
 */
final class RecordServedBanner
{
    public function __construct(
        private readonly ServedBanners $served,
        private readonly BannerHistory $history,
    ) {
    }

    /** True when a new version was added. */
    public function record(string $siteId, string $banner, \DateTimeImmutable $now): bool
    {
        $current = $this->served->current($siteId, HostedBanner::from($banner));
        $latest = $this->history->latestFingerprint($siteId, $current->banner);
        if ($latest === $current->fingerprint()) {
            return false;
        }
        $this->history->add($current, $now);

        return true;
    }
}
