<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\AnonymousBiViewManager;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TrackingSourceViewsAndHealthTest extends TestCase
{
    private Connection $db;
    private string $yesterday;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement(<<<'SQL'
CREATE TABLE events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    website_token TEXT,
    created_at TEXT,
    event_name TEXT,
    url TEXT,
    referrer TEXT,
    device_class TEXT,
    viewport_bucket TEXT,
    privacy_mode TEXT,
    tracking_source TEXT NOT NULL DEFAULT 'tracker',
    archived_at TEXT,
    goal_event TEXT,
    geo_area TEXT
)
SQL);
        $this->db->executeStatement(<<<'SQL'
CREATE TABLE analytics_archive_events (
    website_token TEXT,
    event_hour TEXT,
    event_name TEXT,
    page_path TEXT,
    referrer_channel TEXT,
    device_class TEXT,
    viewport_bucket TEXT,
    privacy_mode TEXT,
    tracking_source TEXT NOT NULL DEFAULT 'tracker',
    event_count INTEGER
)
SQL);
        $this->db->executeStatement(<<<'SQL'
CREATE TABLE analytics_archive_goals (
    website_token TEXT,
    event_day TEXT,
    goal_event TEXT,
    privacy_mode TEXT,
    event_count INTEGER
)
SQL);
        $this->db->executeStatement(<<<'SQL'
CREATE TABLE analytics_archive_geo_events (
    website_token TEXT,
    event_day TEXT,
    event_name TEXT,
    geo_area TEXT,
    privacy_mode TEXT,
    event_count INTEGER
)
SQL);
        $this->yesterday = gmdate('Y-m-d', time() - 86400);
        (new AnonymousBiViewManager($this->db))->regenerate(5, 10);
    }

    public function testTrackingSourceIsLastAfterConsentModeAndAbsentFromGoalsAndGeo(): void
    {
        foreach ([
            'bi_anonymous_events_v1',
            'bi_anonymous_daily_v1',
            'bi_anonymous_daily_rollup_v1',
        ] as $view) {
            $cols = $this->db->fetchFirstColumn("SELECT name FROM pragma_table_info('".$view."') ORDER BY cid");
            self::assertSame('consent_mode', $cols[count($cols) - 2], $view);
            self::assertSame('tracking_source', $cols[count($cols) - 1], $view);
        }

        $coverageCols = $this->db->fetchFirstColumn("SELECT name FROM pragma_table_info('bi_anonymous_coverage_v1') ORDER BY cid");
        self::assertSame('tracking_source', $coverageCols[count($coverageCols) - 1]);

        foreach (['bi_anonymous_goals_v1', 'bi_anonymous_geo_events_v1'] as $view) {
            $cols = $this->db->fetchFirstColumn("SELECT name FROM pragma_table_info('".$view."') ORDER BY cid");
            self::assertNotContains('tracking_source', $cols, $view);
        }
    }

    public function testThresholdAppliesSeparatelyPerTrackingSource(): void
    {
        // 3 tracker + 3 log = 6 total, but neither reaches threshold 5 on its own.
        for ($i = 0; $i < 3; ++$i) {
            $this->db->insert('events', [
                'website_token' => 'site',
                'created_at' => $this->yesterday.' 10:00:00',
                'event_name' => 'view',
                'url' => '/',
                'referrer' => 'search',
                'device_class' => 'desktop',
                'viewport_bucket' => 'large',
                'privacy_mode' => 'anonymous',
                'tracking_source' => 'tracker',
            ]);
            $this->db->insert('events', [
                'website_token' => 'site',
                'created_at' => $this->yesterday.' 10:00:00',
                'event_name' => 'view',
                'url' => '/',
                'referrer' => 'search',
                'device_class' => 'desktop',
                'viewport_bucket' => 'large',
                'privacy_mode' => 'anonymous',
                'tracking_source' => 'log',
            ]);
        }

        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM bi_anonymous_events_v1'));

        // Adding 2 more tracker rows crosses 5 for tracker only; log stays suppressed.
        for ($i = 0; $i < 2; ++$i) {
            $this->db->insert('events', [
                'website_token' => 'site',
                'created_at' => $this->yesterday.' 10:00:00',
                'event_name' => 'view',
                'url' => '/',
                'referrer' => 'search',
                'device_class' => 'desktop',
                'viewport_bucket' => 'large',
                'privacy_mode' => 'anonymous',
                'tracking_source' => 'tracker',
            ]);
        }

        $rows = $this->db->fetchAllAssociative('SELECT tracking_source, event_count FROM bi_anonymous_events_v1');
        self::assertSame([['tracking_source' => 'tracker', 'event_count' => 5]], $rows);
    }

    /** @return iterable<string, array{string, string}> source and event name */
    public static function sourcesBesideTheTracker(): iterable
    {
        yield 'access log' => ['log', 'log_crawler'];
        yield 'MCP server' => ['mcp', 'mcp_tool_call'];
    }

    #[DataProvider('sourcesBesideTheTracker')]
    public function testTrackerFilteredViewsAreUnchangedAfterOtherRowsArrive(string $source, string $event): void
    {
        for ($i = 0; $i < 6; ++$i) {
            $this->db->insert('events', [
                'website_token' => 'site',
                'created_at' => $this->yesterday.' 10:00:00',
                'event_name' => 'view',
                'url' => '/',
                'referrer' => 'search',
                'device_class' => 'desktop',
                'viewport_bucket' => 'large',
                'privacy_mode' => 'anonymous',
                'tracking_source' => 'tracker',
            ]);
        }

        $views = [
            'bi_anonymous_events_v1',
            'bi_anonymous_daily_v1',
            'bi_anonymous_daily_rollup_v1',
            'bi_anonymous_coverage_v1',
        ];
        $before = [];
        foreach ($views as $view) {
            $before[$view] = $this->db->fetchAllAssociative(
                "SELECT * FROM {$view} WHERE tracking_source = 'tracker'",
            );
        }

        for ($i = 0; $i < 8; ++$i) {
            $this->db->insert('events', [
                'website_token' => 'site',
                'created_at' => $this->yesterday.' 10:00:00',
                'event_name' => $event,
                'url' => '/',
                'referrer' => 'direct',
                'device_class' => 'bot',
                'viewport_bucket' => 'unknown',
                'privacy_mode' => 'anonymous',
                'tracking_source' => $source,
            ]);
        }

        foreach ($views as $view) {
            $after = $this->db->fetchAllAssociative(
                "SELECT * FROM {$view} WHERE tracking_source = 'tracker'",
            );
            self::assertSame($before[$view], $after, $view);
        }
        self::assertSame(
            [['event_name' => $event, 'event_count' => 8]],
            $this->db->fetchAllAssociative('SELECT event_name, event_count FROM bi_anonymous_events_v1 WHERE tracking_source = ?', [$source]),
        );
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM bi_anonymous_goals_v1'));
        self::assertSame(0, (int) $this->db->fetchOne('SELECT COUNT(*) FROM bi_anonymous_geo_events_v1'));
    }
}
