<?php

declare(strict_types=1);

namespace App\Entities\ConsentBanner;

/** Keeps every version of every website's banner. Versions are only ever added. */
interface BannerHistory
{
    /** The fingerprint of the version added last, or null before the first. */
    public function latestFingerprint(string $siteId, HostedBanner $banner): ?string;

    public function add(BannerVersion $version, \DateTimeImmutable $firstServed): void;

    /** @return list<BannerRecord> one website's versions, in the order they were added */
    public function records(string $siteId): array;

    /** The version's content, or null when the banner was off or the ID is unknown. */
    public function content(int $id): ?BannerContent;
}
