<?php

declare(strict_types=1);

namespace App\Entities\ConsentBanner;

/**
 * One website's banner as it is served now: its content, or none while the
 * banner is turned off. The website's domain and the application's release are
 * noted for the reader; on their own they do not make a new version.
 */
final class BannerVersion
{
    public function __construct(
        public readonly string $siteId,
        public readonly HostedBanner $banner,
        public readonly string $website,
        public readonly string $release,
        public readonly ?BannerContent $content,
    ) {
    }

    public function fingerprint(): string
    {
        return $this->content?->fingerprint() ?? hash('sha256', 'off');
    }
}
