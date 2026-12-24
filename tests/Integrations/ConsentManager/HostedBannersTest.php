<?php

declare(strict_types=1);

namespace App\Tests\Integrations\ConsentManager;

use App\Entities\ConsentBanner\HostedBanner;
use App\Entities\ConsentBanner\RequestFormKeys;
use App\Integrations\ConsentManager\HostedBanners;
use App\Integrations\TagManager\CustomDataSettingsProperties;
use App\Integrations\TagManager\PeastCustomCodeSyntax;
use App\Service\AggregateConfigLoader;
use App\Service\AppBranding;
use App\Service\DropInScripts;
use App\Service\InstalledRelease;
use App\Service\SiteScriptConfig;
use App\Service\StandaloneConsentSettings;
use App\Service\WebsiteConfigManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/** Reads the real banner sources, so a change to how a script carries its settings fails here. */
final class HostedBannersTest extends TestCase
{
    private const KEY = 'gsk_abababababababababababababababababababab';

    private string $directory;
    private string $siteId;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 3);
        $this->directory = sys_get_temp_dir().'/aggregate-banners-'.bin2hex(random_bytes(8));
        $files = new Filesystem();
        $files->mkdir($this->directory.'/config/tag-manager/sites');
        foreach (['public/consent.js', 'public/consent.css'] as $file) {
            $files->copy($root.'/'.$file, $this->directory.'/'.$file);
        }
        $files->mirror($root.'/micro-consent-dropins', $this->directory.'/micro-consent-dropins');
        file_put_contents($this->directory.'/config/aggregate.yaml', Yaml::dump(['app_host' => 'https://analytics.example']));
        file_put_contents($this->directory.'/config/websites.yaml', Yaml::dump(['websites' => [
            ['name' => 'Shop', 'domain' => 'shop.example', 'token' => 'public-website-token'],
        ]]));
        $this->siteId = SiteScriptConfig::idForToken('public-website-token');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testKeepsWhatEachBannerServesWithoutTheFormsKeys(): void
    {
        $this->settings([
            'consent_manager' => ['enabled' => true, 'name' => 'Shop', 'privacy_requests' => [
                'enabled' => true, 'grant_url' => 'https://grant.example', 'site_key' => self::KEY,
            ]],
            'standalone_consent' => ['grant_url' => 'https://grant.example', 'grant_site_key' => self::KEY],
        ]);
        $served = [
            'builtin' => $this->scripts()->consentScript(false, $this->siteId)['content'],
            'standalone' => $this->scripts()->standaloneConsentScript(false, $this->siteId)['content'],
        ];

        foreach (HostedBanner::cases() as $banner) {
            $version = $this->banners()->current($this->siteId, $banner);
            self::assertStringContainsString(self::KEY, $served[$banner->value]);
            self::assertSame(
                str_replace(self::KEY, RequestFormKeys::SITE_KEY, $served[$banner->value]),
                $version->content?->served(),
                $banner->label(),
            );
            self::assertSame('shop.example', $version->website);
        }
    }

    public function testAHandEditAndAnUpdateOfTheDefaultWordingAreNewVersions(): void
    {
        $fingerprint = fn (): string => $this->banners()->current($this->siteId, HostedBanner::BuiltIn)->fingerprint();
        $first = $fingerprint();
        self::assertSame($first, $fingerprint());

        $this->settings(['consent_manager' => ['text' => ['title' => 'Edited by hand']]]);
        $edited = $fingerprint();
        self::assertNotSame($first, $edited);

        $file = $this->directory.'/public/consent.js';
        file_put_contents($file, str_replace('Reject all optional categories', 'Reject everything optional', (string) file_get_contents($file), $changed));
        self::assertGreaterThan(0, $changed);
        self::assertNotSame($edited, $fingerprint());

        file_put_contents($this->directory.'/public/consent.css', "\n.ac-consent { color: #123456; }\n", FILE_APPEND);
        self::assertCount(4, array_unique([$first, $edited, $fingerprint(), hash('sha256', 'off')]));
    }

    public function testATurnedOffBannerHasNoContent(): void
    {
        $this->settings(['consent_manager' => ['enabled' => false]]);

        self::assertNull($this->banners()->current($this->siteId, HostedBanner::BuiltIn)->content);
    }

    /** @param array<string, mixed> $settings */
    private function settings(array $settings): void
    {
        file_put_contents($this->directory.'/config/tag-manager/sites/'.$this->siteId.'.yaml', Yaml::dump($settings, 8));
    }

    private function banners(): HostedBanners
    {
        return new HostedBanners($this->scripts(), $this->sites(), new InstalledRelease($this->directory));
    }

    private function scripts(): DropInScripts
    {
        $config = new AggregateConfigLoader($this->directory, 'test');

        return new DropInScripts(
            $config,
            new WebsiteConfigManager($this->directory),
            new AppBranding($config, $this->directory),
            $this->directory,
            sites: $this->sites(),
            standalone: new StandaloneConsentSettings($this->sites()),
        );
    }

    private function sites(): SiteScriptConfig
    {
        return new SiteScriptConfig(
            new WebsiteConfigManager($this->directory),
            $this->directory,
            'test',
            properties: new CustomDataSettingsProperties(),
            syntax: new PeastCustomCodeSyntax(),
        );
    }
}
