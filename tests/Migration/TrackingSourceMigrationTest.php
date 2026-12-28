<?php

declare(strict_types=1);

namespace App\Tests\Migration;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDB1060Platform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;
use Doctrine\DBAL\Schema\Comparator;
use Doctrine\DBAL\Schema\Schema;
use DoctrineMigrations\Version20261007220000;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once dirname(__DIR__, 2).'/migrations/Version20261007220000.php';

final class TrackingSourceMigrationTest extends TestCase
{
    private const TABLES = ['events', 'analytics_archive_events'];

    #[DataProvider('platforms')]
    public function testBothTablesGetADefaultedColumnOnceOnEveryEngine(AbstractPlatform $platform): void
    {
        $connection = $this->createStub(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn($platform);
        $from = new Schema();
        foreach (self::TABLES as $table) {
            $from->createTable($table)->addColumn('event_name', 'string', ['length' => 191]);
        }
        $to = clone $from;
        (new Version20261007220000($connection, new NullLogger()))->up($to);

        foreach (self::TABLES as $table) {
            // The previous release keeps inserting without the column while a cluster updates.
            self::assertSame('tracker', $to->getTable($table)->getColumn('tracking_source')->getDefault());
        }
        $sql = implode(";\n", $platform->getAlterSchemaSQL((new Comparator($platform))->compareSchemas($from, $to)));
        self::assertStringNotContainsStringIgnoringCase('DROP TABLE', $sql, 'Adding the column does not rebuild the table');

        // Applying it again changes nothing.
        $again = clone $to;
        (new Version20261007220000($connection, new NullLogger()))->up($again);
        self::assertSame([], $platform->getAlterSchemaSQL((new Comparator($platform))->compareSchemas($to, $again)));
    }

    public static function platforms(): iterable
    {
        yield 'PostgreSQL' => [new PostgreSQLPlatform()];
        yield 'MySQL 8' => [new MySQL80Platform()];
        yield 'MariaDB 10.6' => [new MariaDB1060Platform()];
        yield 'SQL Server' => [new SQLServerPlatform()];
        yield 'SQLite' => [new SQLitePlatform()];
    }

    public function testTheColumnExistsBeforeAnyMigrationBuildsViewsThatReadIt(): void
    {
        foreach (glob(dirname(__DIR__, 2).'/migrations/Version*.php') ?: [] as $file) {
            if (str_contains((string) file_get_contents($file), 'use App\Service\AnonymousBiView')) {
                self::assertGreaterThan('Version20261007220000', basename($file, '.php'));
            }
        }
    }
}
