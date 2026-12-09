<?php

declare(strict_types=1);

namespace App\Tests\Integrations\WebsiteScope;

use App\Entities\WebsiteScope\ScopeId;
use App\Integrations\WebsiteScope\CatalogScopeOverrides;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeCatalog;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * Reads and changes a website's or group's own settings in its scope file.
 */
final class CatalogScopeOverridesTest extends TestCase
{
    private const TOKEN = 'token-a-12345678901234567890123456';

    private string $projectDir;

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $this->projectDir = sys_get_temp_dir().'/aggregate-scope-overrides-'.$suffix;
        mkdir($this->projectDir.'/config', 0700, true);
        file_put_contents($this->projectDir.'/config/aggregate.yaml', Yaml::dump([
            'collection_profile' => 'standard',
        ]));
        $site = ['name' => 'Example shop', 'domain' => 'shop.example', 'token' => self::TOKEN];
        file_put_contents(
            $this->projectDir.'/config/websites.yaml',
            Yaml::dump(['websites' => [$site]]),
        );
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testAScopeWithNoFileHasNoSettingsOfItsOwn(): void
    {
        $website = ScopeId::website(WebsiteConfigManager::idForToken(self::TOKEN));

        self::assertSame([], $this->overrides()->own($website));
    }

    public function testChangeSetsAndRemovesOnlyTheNamedSettings(): void
    {
        $catalog = new WebsiteScopeCatalog($this->projectDir, 'test');
        $group = ScopeId::group($catalog->createGroup('Brands'));
        $overrides = new CatalogScopeOverrides($catalog);

        $overrides->change($group, [
            'collection_profile' => 'strict',
            'anonymous_tracking_enabled' => false,
        ], []);
        $overrides->change($group, ['google_consent_mode' => 'updates'], ['collection_profile']);

        self::assertSame([
            'anonymous_tracking_enabled' => false,
            'google_consent_mode' => 'updates',
        ], $this->sorted($this->overrides()->own($group)));
    }

    public function testAnInvalidChangeWritesNothing(): void
    {
        $website = ScopeId::website(WebsiteConfigManager::idForToken(self::TOKEN));
        $overrides = $this->overrides();
        $overrides->change($website, ['collection_profile' => 'strict'], []);

        try {
            $overrides->change($website, ['collection_profile' => 'loose'], []);
            self::fail('An invalid profile was saved.');
        } catch (\InvalidArgumentException) {
        }

        self::assertSame(['collection_profile' => 'strict'], $this->overrides()->own($website));
    }

    private function overrides(): CatalogScopeOverrides
    {
        return new CatalogScopeOverrides(new WebsiteScopeCatalog($this->projectDir, 'test'));
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
