<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\AnalyticsDataLifecyclePolicy;
use App\Service\AnalyticsRetentionService;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class LogRetentionPolicyTest extends TestCase
{
    public function testLogRetentionDefaultsTo90DaysAndAllowsIndependentPeriod(): void
    {
        $defaults = AnalyticsDataLifecyclePolicy::validate([]);
        self::assertSame(90, $defaults[AnalyticsDataLifecyclePolicy::KEY_LOG_RETENTION_DAYS]);

        $custom = AnalyticsDataLifecyclePolicy::validate([
            AnalyticsDataLifecyclePolicy::KEY_ARCHIVING_ENABLED => true,
            AnalyticsDataLifecyclePolicy::KEY_ARCHIVE_AFTER_DAYS => 90,
            AnalyticsDataLifecyclePolicy::KEY_RETENTION_ENABLED => true,
            AnalyticsDataLifecyclePolicy::KEY_ANONYMOUS_RETENTION_DAYS => 365,
            AnalyticsDataLifecyclePolicy::KEY_ENHANCED_RETENTION_DAYS => 90,
            AnalyticsDataLifecyclePolicy::KEY_LOG_RETENTION_DAYS => 30,
            AnalyticsDataLifecyclePolicy::KEY_ARCHIVE_RETENTION_DAYS => 730,
        ]);

        self::assertSame(30, $custom[AnalyticsDataLifecyclePolicy::KEY_LOG_RETENTION_DAYS]);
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
