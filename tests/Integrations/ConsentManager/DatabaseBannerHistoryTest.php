<?php

declare(strict_types=1);

namespace App\Tests\Integrations\ConsentManager;

use App\Entities\ConsentBanner\BannerContent;
use App\Entities\ConsentBanner\BannerVersion;
use App\Entities\ConsentBanner\HostedBanner;
use App\Integrations\ConsentManager\DatabaseBannerHistory;
use App\Tests\Support\MemoryBannerHistory;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDB1060Platform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261224000000;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 3).'/migrations/Version20261224000000.php';

final class DatabaseBannerHistoryTest extends TestCase
{
    private const SITE = 'aaaaaaaaaaaaaaaaaaaaaaaa';

    public function testKeepsVersionsInOrderAndReturnsTheirContentUnchanged(): void
    {
        $history = new DatabaseBannerHistory($this->connection());
        $script = "// ’é ✓ \u{1F36A} \\ \"quoted\"\nshow(".BannerContent::SETTINGS_MARK.");\n";
        $content = new BannerContent(['name' => 'Café ’', 'consentLifetimeDays' => 180, 'respectGpc' => false], $script);
        self::assertNull($history->latestFingerprint(self::SITE, HostedBanner::BuiltIn));

        $history->add(new BannerVersion(self::SITE, HostedBanner::BuiltIn, 'shop.example', '2026.12.24', $content), new \DateTimeImmutable('2026-12-24 01:30:00 +02:00'));
        $history->add(MemoryBannerHistory::off(), new \DateTimeImmutable('2026-12-25 08:00:00 UTC'));

        self::assertSame(MemoryBannerHistory::off()->fingerprint(), $history->latestFingerprint(self::SITE, HostedBanner::BuiltIn));
        self::assertNull($history->latestFingerprint(self::SITE, HostedBanner::Standalone));
        [$first, $second] = $history->records(self::SITE);
        self::assertSame('2026-12-23T23:30:00+00:00', $first->firstServed->format('c'), 'kept in UTC');
        self::assertSame([false, true], [$first->isOff, $second->isOff]);
        self::assertSame(['shop.example', '2026.12.24', $content->fingerprint()], [$first->website, $first->release, $first->fingerprint]);

        $kept = $history->content($first->id);
        self::assertSame($script, $kept?->script);
        self::assertSame($content->settings, $kept->settings);
        self::assertSame($content->fingerprint(), $kept->fingerprint());
        self::assertNull($history->content($second->id));
        self::assertNull($history->content(99));
    }

    public function testVersionsThatDifferOnlyInSettingsShareOneScript(): void
    {
        $connection = $this->connection();
        $history = new DatabaseBannerHistory($connection);
        foreach (['First', 'Second', 'Third'] as $title) {
            $history->add(MemoryBannerHistory::banner($title), new \DateTimeImmutable('2026-12-24 UTC'));
        }

        self::assertSame(3, (int) $connection->fetchOne('SELECT COUNT(*) FROM consent_banner_history'));
        self::assertSame(1, (int) $connection->fetchOne('SELECT COUNT(*) FROM consent_banner_scripts'));
    }

    #[DataProvider('platforms')]
    public function testTheTablesHoldALargeScriptOnEveryEngine(AbstractPlatform $platform): void
    {
        $schema = new Schema();
        (new Version20261224000000($this->createStub(Connection::class), new NullLogger()))->up($schema);
        $sql = implode(";\n", $platform->getCreateTablesSQL($schema->getTables()));

        self::assertStringContainsString('IDX_CONSENT_BANNER_SITE', $sql);
        if ($platform instanceof AbstractMySQLPlatform) {
            self::assertMatchesRegularExpression('/content LONGTEXT/', $sql);
        }
        if ($platform instanceof SQLServerPlatform) {
            self::assertMatchesRegularExpression('/content VARCHAR\(MAX\)/', $sql);
        }
    }

    public static function platforms(): iterable
    {
        yield 'PostgreSQL' => [new PostgreSQLPlatform()];
        yield 'MySQL 8' => [new MySQL80Platform()];
        yield 'MariaDB 10.6' => [new MariaDB1060Platform()];
        yield 'SQL Server' => [new SQLServerPlatform()];
        yield 'SQLite' => [new SQLitePlatform()];
    }

    private function connection(): Connection
    {
        if (!in_array('sqlite', \PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('pdo_sqlite is required.');
        }
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = new Schema();
        (new Version20261224000000($connection, new NullLogger()))->up($schema);
        foreach ($connection->getDatabasePlatform()->getCreateTablesSQL($schema->getTables()) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }
}
