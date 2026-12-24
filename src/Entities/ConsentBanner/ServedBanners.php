<?php

declare(strict_types=1);

namespace App\Entities\ConsentBanner;

/** The banners this installation serves right now. */
interface ServedBanners
{
    /** @throws \Throwable when the banner's settings or script cannot be read */
    public function current(string $siteId, HostedBanner $banner): BannerVersion;
}
