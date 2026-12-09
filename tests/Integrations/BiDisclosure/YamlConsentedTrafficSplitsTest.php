<?php

declare(strict_types=1);

namespace App\Tests\Integrations\BiDisclosure;

use App\Entities\BiDisclosure\ConsentedTrafficSplit;
use App\Integrations\BiDisclosure\YamlConsentedTrafficSplits;
use App\Service\AggregateConfigLoader;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

final class YamlConsentedTrafficSplitsTest extends TestCase
{
    private const VARIABLE = 'SPLIT_OUT_CONSENTED_TRAFFIC';

    private string $projectDir;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-consented-split-'.bin2hex(random_bytes(6));
        mkdir($this->projectDir.'/config', 0700, true);
        file_put_contents($this->projectDir.'/config/aggregate.yaml', Yaml::dump(['anonymous_min_cell_count' => 5]));
    }

    protected function tearDown(): void
    {
        unset($_ENV[self::VARIABLE], $_SERVER[self::VARIABLE]);
        (new Filesystem())->remove($this->projectDir);
    }

    public function testTheSettingIsSavedBesideTheThresholds(): void
    {
        $splits = new YamlConsentedTrafficSplits(new AggregateConfigLoader($this->projectDir, 'test'));
        self::assertFalse($splits->current()->isSplitOut());

        $splits->save(ConsentedTrafficSplit::splitOut());

        self::assertTrue((new YamlConsentedTrafficSplits(new AggregateConfigLoader($this->projectDir, 'test')))->current()->isSplitOut());
        self::assertFalse($splits->isOverriddenByEnvironment());
    }

    public function testTheEnvironmentWins(): void
    {
        $_ENV[self::VARIABLE] = 'true';
        $splits = new YamlConsentedTrafficSplits(new AggregateConfigLoader($this->projectDir, 'test'));

        self::assertTrue($splits->current()->isSplitOut());
        self::assertTrue($splits->isOverriddenByEnvironment());
    }
}
