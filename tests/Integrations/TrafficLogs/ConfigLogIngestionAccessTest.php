<?php

declare(strict_types=1);

namespace App\Tests\Integrations\TrafficLogs;

use App\Integrations\TrafficLogs\ConfigLogIngestionAccess;
use App\Service\AggregateConfigLoader;
use App\Service\FeatureFlags;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeCatalog;
use App\Service\WebsiteScopeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

final class ConfigLogIngestionAccessTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-log-access-'.bin2hex(random_bytes(5));
        mkdir($this->projectDir.'/config', 0700, true);
        file_put_contents($this->projectDir.'/config/websites.yaml', Yaml::dump([
            'websites' => [
                ['name' => 'Site A', 'domain' => 'a.example', 'token' => 'site-a'],
            ],
        ]));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testRefusesWhenFeatureFlagIsOffByDefault(): void
    {
        $this->writeConfig([]);

        $reason = $this->access()->rejectionReason('site-a');

        self::assertNotNull($reason);
        self::assertStringContainsString('disabled', strtolower($reason));
    }

    public function testRefusesWhenStrictProfileIsActive(): void
    {
        $this->writeConfig([
            'feature_flags' => ['log_ingestion' => ['enabled' => true]],
            'collection_profile' => 'strict',
        ]);

        $reason = $this->access()->rejectionReason('site-a');

        self::assertNotNull($reason);
        self::assertStringContainsString('strict', strtolower($reason));
    }

    public function testRefusesWhenTrackingIsDisabled(): void
    {
        $this->writeConfig([
            'feature_flags' => ['log_ingestion' => ['enabled' => true]],
            'anonymous_tracking_enabled' => false,
        ]);

        $reason = $this->access()->rejectionReason('site-a');

        self::assertNotNull($reason);
        self::assertStringContainsString('disabled', strtolower($reason));
    }

    public function testAllowsStandardEnabledWebsiteWhenFlagIsOn(): void
    {
        $this->writeConfig([
            'feature_flags' => ['log_ingestion' => ['enabled' => true]],
            'collection_profile' => 'standard',
            'anonymous_tracking_enabled' => true,
        ]);

        self::assertNull($this->access()->rejectionReason('site-a'));
    }

    public function testRefusesATokenNoWebsiteHas(): void
    {
        $this->writeConfig(['feature_flags' => ['log_ingestion' => ['enabled' => true]]]);

        self::assertTrue($this->access()->isRegistered('site-a'));
        self::assertFalse($this->access()->isRegistered('site-aa'));
        self::assertStringContainsString(
            'No registered website',
            (string) $this->access()->rejectionReason('site-aa'),
        );
    }

    /** @param array<string, mixed> $config */
    private function writeConfig(array $config): void
    {
        file_put_contents($this->projectDir.'/config/aggregate.yaml', Yaml::dump($config));
    }

    private function access(): ConfigLogIngestionAccess
    {
        $loader = new AggregateConfigLoader($this->projectDir, 'test');
        $catalog = new WebsiteScopeCatalog($this->projectDir, 'test');

        return new ConfigLogIngestionAccess(
            new FeatureFlags($loader),
            new WebsiteScopeResolver($loader, $catalog),
            new WebsiteConfigManager($this->projectDir),
        );
    }
}
