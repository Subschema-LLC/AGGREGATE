<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\AnonymousBiViewManager;
use App\Service\AnonymousBiViewSqlBuilder;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use PHPUnit\Framework\TestCase;

/**
 * Runs the bi_anonymous_* views on SQLite with anonymous and consented traffic,
 * once with consented traffic pooled (the default) and once split out. The
 * fresh-install job runs a consented scenario on every engine.
 */
final class ConsentedBiViewRowsTest extends TestCase
{
    private Connection $db;
    private string $yesterday;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->db->executeStatement("CREATE TABLE events (id INTEGER PRIMARY KEY, website_token TEXT, created_at TEXT, event_name TEXT, url TEXT, referrer TEXT, device_class TEXT, viewport_bucket TEXT, privacy_mode TEXT, tracking_source TEXT DEFAULT 'tracker', archived_at TEXT, goal_event TEXT, geo_area TEXT)");
        $this->db->executeStatement("CREATE TABLE analytics_archive_events (website_token TEXT, event_hour TEXT, event_name TEXT, page_path TEXT, referrer_channel TEXT, device_class TEXT, viewport_bucket TEXT, privacy_mode TEXT, tracking_source TEXT DEFAULT 'tracker', event_count INTEGER)");
        $this->db->executeStatement('CREATE TABLE analytics_archive_goals (website_token TEXT, event_day TEXT, goal_event TEXT, privacy_mode TEXT, event_count INTEGER)');
        $this->db->executeStatement('CREATE TABLE analytics_archive_geo_events (website_token TEXT, event_day TEXT, event_name TEXT, geo_area TEXT, privacy_mode TEXT, event_count INTEGER)');
        $this->yesterday = gmdate('Y-m-d', time() - 86400);

        // Both modes reach the minimum: split.
        $this->send('anonymous', '/both', 6, 9);
        $this->send('enhanced', '/both', 5, 9, '17');
        // 1 anonymous and 6 consented: combined when pooled.
        $this->send('anonymous', '/mix', 1, 10);
        $this->send('enhanced', '/mix', 6, 10, '42');
        $this->send('anonymous', '/anon', 7, 11);
        // Too small unless consented traffic is split out.
        $this->send('enhanced', '/tiny', 2, 12, '05');
        // A consented row stored before paths were coarsened never reaches the page views.
        $this->send('enhanced', '/legacy', 9, 13, '00', 'https://example.com/legacy?email=a@example.com');
        // A split hour and a combined hour: the day must stay combined, or the
        // daily anonymous row minus the hourly one would reveal the hidden 1.
        $this->send('anonymous', '/c', 6, 15);
        $this->send('enhanced', '/c', 6, 15, '10');
        $this->send('anonymous', '/c', 1, 16);
        $this->send('enhanced', '/c', 6, 16, '10');
        // Goals: 3 anonymous and 4 consented, combined into 7.
        $this->send('anonymous', '/g', 3, 14, '00', null, 'signup');
        $this->send('enhanced', '/g', 4, 14, '30', null, 'signup');
    }

    public function testPooledByDefaultSplitsACellOnlyWhenBothPartsReachTheMinimum(): void
    {
        $this->build(false);

        self::assertSame([
            ['/anon', 'anonymous', 7],
            ['/both', 'anonymous', 6],
            ['/both', 'consented', 5],
            ['/c', 'anonymous', 6],
            ['/c', 'combined', 7],
            ['/c', 'consented', 6],
            ['/g', 'combined', 7],
            ['/mix', 'combined', 7],
        ], $this->rows("SELECT page_path, consent_mode, event_count FROM bi_anonymous_events_v1 WHERE event_name = 'view' ORDER BY 1, 2"));
        self::assertSame([
            ['/anon', 'anonymous', 7],
            ['/both', 'anonymous', 6],
            ['/both', 'consented', 5],
            ['/c', 'combined', 19],
            ['/g', 'combined', 7],
            ['/mix', 'combined', 7],
        ], $this->rows("SELECT page_group, consent_mode, event_count FROM bi_anonymous_daily_v1 WHERE event_name = 'view' ORDER BY 1, 2"));
        self::assertSame([['signup', 'combined', 7]], $this->rows('SELECT goal_event, consent_mode, event_count FROM bi_anonymous_goals_v1'));
    }

    public function testTheRollUpAddsUpAndItsPooledRowsAreCombined(): void
    {
        $this->build(false);

        $rows = $this->rows("SELECT detail_level, consent_mode, SUM(event_count) FROM bi_anonymous_daily_rollup_v1 WHERE event_name = 'view' GROUP BY detail_level, consent_mode ORDER BY 1, 2");
        foreach ($rows as [$level, $mode]) {
            self::assertTrue($level === 'page_channel_device' || $mode === 'combined', $level.' '.$mode);
        }
        // Everything but the 2 consented /tiny views, which stay below the minimum.
        self::assertSame(51, array_sum(array_column($rows, 2)));
    }

    public function testSplitOutShowsConsentedRowsAtAnyCountAndAnonymousRowsKeepTheMinimum(): void
    {
        $this->build(true);

        self::assertSame([
            ['/anon', 'anonymous', 7],
            ['/both', 'anonymous', 6],
            ['/both', 'consented', 5],
            ['/c', 'anonymous', 6],
            ['/c', 'consented', 6],
            ['/c', 'consented', 6],
            ['/g', 'consented', 4],
            ['/mix', 'consented', 6],
            ['/tiny', 'consented', 2],
        ], $this->rows("SELECT page_path, consent_mode, event_count FROM bi_anonymous_events_v1 WHERE event_name = 'view' ORDER BY 1, 2, 3"));
        self::assertSame([['signup', 'consented', 4]], $this->rows('SELECT goal_event, consent_mode, event_count FROM bi_anonymous_goals_v1'));
        self::assertSame(
            [],
            $this->rows("SELECT consent_mode FROM bi_anonymous_daily_rollup_v1 WHERE detail_level <> 'page_channel_device' AND consent_mode <> 'anonymous'"),
        );
    }

    public function testNoViewShowsAConsentedRowWithAFullUrl(): void
    {
        foreach ([false, true] as $split) {
            $this->build($split);
            self::assertSame([], $this->rows("SELECT page_path FROM bi_anonymous_events_v1 WHERE page_path NOT LIKE '/%' OR page_path = '/legacy'"));
            self::assertSame([], $this->rows("SELECT page_group FROM bi_anonymous_daily_v1 WHERE page_group NOT LIKE '/%' OR page_group = '/legacy'"));
        }
    }

    public function testTheThresholdIsReadFromEitherPolicy(): void
    {
        foreach ([false, true] as $split) {
            $sql = new AnonymousBiViewSqlBuilder(new PostgreSQLPlatform(), 'UTC', null, [], $split);
            self::assertSame(7, AnonymousBiViewManager::thresholdFromDefinition($sql->eventViewSql(7)));
        }
    }

    /** @return list<list<int|string>> */
    private function rows(string $sql): array
    {
        return array_map(
            static fn (array $row): array => array_map(static fn (mixed $value): int|string => is_numeric($value) ? (int) $value : (string) $value, $row),
            $this->db->fetchAllNumeric($sql),
        );
    }

    private function build(bool $splitOut): void
    {
        $sql = new AnonymousBiViewSqlBuilder(new SQLitePlatform(), 'UTC', null, [], $splitOut);
        $views = [
            'bi_anonymous_events_v1' => $sql->eventViewSql(5),
            'bi_anonymous_goals_v1' => $sql->goalViewSql(5),
            'bi_anonymous_geo_events_v1' => $sql->geoViewSql(10),
            'bi_anonymous_daily_v1' => $sql->dailyViewSql(5),
            'bi_anonymous_daily_rollup_v1' => $sql->rollupViewSql(5),
            'bi_anonymous_coverage_v1' => $sql->coverageViewSql(5),
        ];
        foreach ($views as $name => $createSql) {
            $this->db->executeStatement($sql->dropViewIfExistsSql($name));
            $this->db->executeStatement($createSql);
        }
    }

    private function send(string $mode, string $path, int $count, int $hour, string $minute = '00', ?string $url = null, ?string $goal = null): void
    {
        for ($i = 0; $i < $count; ++$i) {
            $this->db->insert('events', [
                'website_token' => 'site',
                'created_at' => sprintf('%s %02d:%s:00', $this->yesterday, $hour, $minute),
                'event_name' => 'view',
                'url' => $url ?? $path,
                'referrer' => 'search',
                'device_class' => 'desktop',
                'viewport_bucket' => 'large',
                'privacy_mode' => $mode,
                'goal_event' => $goal,
            ]);
        }
    }
}
