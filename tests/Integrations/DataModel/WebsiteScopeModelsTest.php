<?php

declare(strict_types=1);

namespace App\Tests\Integrations\DataModel;

use App\Integrations\DataModel\WebsiteScopeModels;
use App\Service\AggregateConfigLoader;
use App\Service\CustomDataSettings;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads the deployment model and the website and group model files, naming each
 * scope as the dashboard does.
 */
final class WebsiteScopeModelsTest extends TestCase
{
    private const TOKEN = 'token-a-12345678901234567890123456';

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-scope-models-'.bin2hex(random_bytes(6));
        mkdir($this->projectDir.'/config', 0700, true);
        file_put_contents($this->projectDir.'/config/aggregate.yaml', Yaml::dump([
            'custom_data_properties' => [
                'plan' => ['description' => 'Plan', 'consent_required' => true, 'column' => 'plan'],
            ],
        ], 5, 2));
        file_put_contents($this->projectDir.'/config/websites.yaml', Yaml::dump([
            'websites' => [['name' => 'Example shop', 'domain' => 'shop.example', 'token' => self::TOKEN]],
        ]));
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testWebsiteAndGroupModelsAreNamedAsTheDashboardShowsThem(): void
    {
        $catalog = new WebsiteScopeCatalog($this->projectDir, 'test');
        $group = $catalog->createGroup('Brands');
        $catalog->saveOverlay('groups', $group, ['custom_data_properties' => [
            'price' => ['description' => '', 'consent_required' => true, 'column' => 'price'],
        ]], []);
        $catalog->saveOverlay('websites', WebsiteConfigManager::idForToken(self::TOKEN), [
            'custom_data_properties' => [
                'event_metadata' => ['description' => '', 'consent_required' => false, 'column' => 'event_metadata'],
            ],
        ], []);

        $models = $this->models();

        self::assertArrayHasKey('plan', $models->deploymentProperties());
        $scopes = $models->scopeProperties();
        self::assertSame(['Brands', 'Example shop'], array_column($scopes, 'label'));
        self::assertArrayHasKey('price', $scopes[0]['properties']);
        self::assertArrayHasKey('event_metadata', $scopes[1]['properties']);
    }

    public function testAScopeThatKeepsTheBroaderModelIsLeftOut(): void
    {
        $catalog = new WebsiteScopeCatalog($this->projectDir, 'test');
        $group = $catalog->createGroup('Brands');
        $catalog->saveOverlay('groups', $group, ['anonymous_tracking_enabled' => true], []);

        self::assertSame([], $this->models()->scopeProperties());
    }

    private function models(): WebsiteScopeModels
    {
        return new WebsiteScopeModels(
            new CustomDataSettings(new AggregateConfigLoader($this->projectDir, 'test')),
            new WebsiteScopeCatalog($this->projectDir, 'test'),
            new WebsiteConfigManager($this->projectDir),
        );
    }
}
