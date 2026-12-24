<?php

declare(strict_types=1);

namespace App\Tests\Integrations\TrafficLogs;

use App\Integrations\TrafficLogs\CollectionLogPathRules;
use App\Service\AggregateConfigLoader;
use App\Service\PrivacySanitizer;
use App\Service\WebsiteScopeCatalog;
use App\Service\WebsiteScopeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class CollectionLogPathRulesTest extends TestCase
{
    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-log-paths-'.bin2hex(random_bytes(5));
        mkdir($this->projectDir.'/config', 0700, true);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testAppliesTheConfiguredExcludedPaths(): void
    {
        $rules = $this->rules("anonymous_excluded_paths: ['/account/**']\n");

        self::assertSame('/account/_redacted', $rules->sanitize('/account/jane.doe@example.com'));
        self::assertTrue($rules->isExcluded('site-a', '/account/_redacted'));
        self::assertFalse($rules->isExcluded('site-a', '/docs'));
        self::assertNull($rules->sanitize("/caf\xE9"), 'raw bytes that are not UTF-8');
    }

    public function testExcludesEverythingWhenTheSettingsCannotBeRead(): void
    {
        self::assertTrue($this->rules("anonymous_excluded_paths: [\n")->isExcluded('site-a', '/docs'));
        self::assertTrue($this->rules('')->isExcluded('', '/docs'), 'no usable website');
    }

    private function rules(string $yaml): CollectionLogPathRules
    {
        file_put_contents($this->projectDir.'/config/aggregate.yaml', $yaml);
        $loader = new AggregateConfigLoader($this->projectDir, 'test');
        $catalog = new WebsiteScopeCatalog($this->projectDir, 'test');

        return new CollectionLogPathRules(new PrivacySanitizer(), new WebsiteScopeResolver($loader, $catalog));
    }
}
