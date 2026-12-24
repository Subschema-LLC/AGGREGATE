<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\AnalyticsDataLifecyclePolicy;
use App\Service\AnalyticsRetentionService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class LogRetentionPolicyTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function policy(int $archiveAfter, int $archiveRetention, ?int $log = null): array
    {
        return [
            AnalyticsDataLifecyclePolicy::KEY_ARCHIVING_ENABLED => true,
            AnalyticsDataLifecyclePolicy::KEY_ARCHIVE_AFTER_DAYS => $archiveAfter,
            AnalyticsDataLifecyclePolicy::KEY_RETENTION_ENABLED => true,
            AnalyticsDataLifecyclePolicy::KEY_ANONYMOUS_RETENTION_DAYS => $archiveRetention,
            AnalyticsDataLifecyclePolicy::KEY_ENHANCED_RETENTION_DAYS => $archiveAfter,
            AnalyticsDataLifecyclePolicy::KEY_ARCHIVE_RETENTION_DAYS => $archiveRetention,
        ] + ($log === null ? [] : [AnalyticsDataLifecyclePolicy::KEY_LOG_RETENTION_DAYS => $log]);
    }

    public function testLogRetentionDefaultsTo90DaysAndAllowsIndependentPeriod(): void
    {
        $key = AnalyticsDataLifecyclePolicy::KEY_LOG_RETENTION_DAYS;

        self::assertSame(90, AnalyticsDataLifecyclePolicy::validate([])[$key]);
        self::assertSame(45, AnalyticsDataLifecyclePolicy::validate(self::policy(30, 730, 45))[$key]);
        // Without retention nothing is deleted, so the period constrains nothing.
        self::assertSame(5, AnalyticsDataLifecyclePolicy::validate([$key => 5])[$key]);
    }

    public function testAnUnsetLogPeriodFitsInsideAPolicyFromBeforeItExisted(): void
    {
        $key = AnalyticsDataLifecyclePolicy::KEY_LOG_RETENTION_DAYS;

        self::assertSame(120, AnalyticsDataLifecyclePolicy::validate(self::policy(120, 730))[$key]);
        self::assertSame(60, AnalyticsDataLifecyclePolicy::validate(self::policy(30, 60))[$key]);
    }

    public function testRefusesALogPeriodThatDeletesRowsBeforeTheyAreArchived(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('at least the archive-after period');

        AnalyticsDataLifecyclePolicy::validate(self::policy(90, 730, 30));
    }

    public function testRefusesALogPeriodLongerThanTheArchive(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('at least the longest raw-data retention period');

        AnalyticsDataLifecyclePolicy::validate(self::policy(30, 60, 90));
    }

    public function testRetentionDeletesLogRowsOnTheirOwnCutoff(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(<<<'SQL'
CREATE TABLE events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    privacy_mode VARCHAR(20) NOT NULL,
    tracking_source VARCHAR(20) NOT NULL DEFAULT 'tracker',
    created_at DATETIME NOT NULL,
    archived_at DATETIME
)
SQL);
        // 45 days old log row (should be deleted at 30d log cutoff)
        $connection->executeStatement(
            "INSERT INTO events (privacy_mode, tracking_source, created_at) VALUES ('anonymous', 'log', '2026-11-09 10:00:00')",
        );
        // 45 days old tracker anonymous row (should be kept at 365d anonymous cutoff)
        $connection->executeStatement(
            "INSERT INTO events (privacy_mode, tracking_source, created_at) VALUES ('anonymous', 'tracker', '2026-11-09 10:00:00')",
        );
        // 10 days old log row (should be kept at 30d log cutoff)
        $connection->executeStatement(
            "INSERT INTO events (privacy_mode, tracking_source, created_at) VALUES ('anonymous', 'log', '2026-12-14 10:00:00')",
        );

        $retention = new AnalyticsRetentionService($connection);
        $anonymousCutoff = new \DateTimeImmutable('2025-12-24 00:00:00', new \DateTimeZone('UTC'));
        $enhancedCutoff = new \DateTimeImmutable('2026-09-25 00:00:00', new \DateTimeZone('UTC'));
        $logCutoff = new \DateTimeImmutable('2026-11-24 00:00:00', new \DateTimeZone('UTC'));

        self::assertSame(
            1,
            $retention->countRawEventsBefore($anonymousCutoff, $enhancedCutoff, $logCutoff),
        );
        self::assertSame(
            1,
            $retention->deleteRawEventsBefore(
                $anonymousCutoff,
                $enhancedCutoff,
                100,
                false,
                static function (): void {},
                $logCutoff,
            ),
        );

        $remaining = $connection->fetchAllAssociative(
            'SELECT tracking_source, created_at FROM events ORDER BY tracking_source, created_at',
        );
        self::assertSame([
            ['tracking_source' => 'log', 'created_at' => '2026-12-14 10:00:00'],
            ['tracking_source' => 'tracker', 'created_at' => '2026-11-09 10:00:00'],
        ], $remaining);
    }
}
