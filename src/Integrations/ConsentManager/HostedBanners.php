<?php

declare(strict_types=1);

namespace App\Integrations\ConsentManager;

use App\Entities\ConsentBanner\BannerContent;
use App\Entities\ConsentBanner\BannerVersion;
use App\Entities\ConsentBanner\HostedBanner;
use App\Entities\ConsentBanner\ServedBanners;
use App\Service\DropInScripts;
use App\Service\InstalledRelease;
use App\Service\SiteScriptConfig;

/**
 * Reads a banner the way it is served: builds the website's script with
 * DropInScripts, as the banner's own address does, and lifts the settings out
 * of the one line that carries them. The readable script is used whatever a
 * website loads; the minified one is built from it and draws the same banner.
 */
final class HostedBanners implements ServedBanners
{
    /** The start of the line that carries the settings, in each banner's script. */
    private const SETTINGS_LINE = [
        'builtin' => 'var consentConfig = ',
        'standalone' => 'window.MicroConsentConfig = ',
    ];

    public function __construct(
        private readonly DropInScripts $scripts,
        private readonly SiteScriptConfig $sites,
        private readonly InstalledRelease $release,
    ) {
    }

    public function current(string $siteId, HostedBanner $banner): BannerVersion
    {
        $site = $this->sites->site($siteId);
        $content = match ($banner) {
            HostedBanner::BuiltIn => $this->sites->consent($siteId)['enabled']
                ? self::content($this->scripts->consentScript(false, $siteId)['content'], $banner)
                : null,
            HostedBanner::Standalone => self::content(
                $this->scripts->standaloneConsentScript(false, $siteId)['content'],
                $banner,
            ),
        };

        return new BannerVersion($siteId, $banner, $site['domain'], $this->release(), $content);
    }

    private static function content(string $script, HostedBanner $banner): BannerContent
    {
        $start = preg_quote(self::SETTINGS_LINE[$banner->value], '/');
        $found = preg_match_all(
            '/^[ \t]*'.$start.'(\{.*\});$/m',
            $script,
            $matches,
            PREG_OFFSET_CAPTURE,
        );
        if ($found !== 1) {
            throw new \RuntimeException('The banner script does not carry its settings once.');
        }
        [$json, $offset] = $matches[1][0];
        $settings = json_decode($json, true, 32, JSON_THROW_ON_ERROR);

        return new BannerContent(
            is_array($settings) ? $settings : [],
            substr_replace($script, BannerContent::SETTINGS_MARK, $offset, strlen($json)),
        );
    }

    /** The installed package's version; empty for a Git checkout, which has none. */
    private function release(): string
    {
        try {
            return (string) ($this->release->read()['version'] ?? '');
        } catch (\RuntimeException) {
            return '';
        }
    }
}
