<?php

declare(strict_types=1);

namespace App\Service;

use App\Entities\BiDisclosure\ConsentMode;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Platforms\SQLitePlatform;
use Doctrine\DBAL\Platforms\SQLServerPlatform;

/**
 * The SQL of the bi_anonymous_* views. They count anonymous and consented
 * (enhanced) events together; each row's consent_mode is anonymous, consented
 * or combined. By default a cell meets the minimum on its total, and is split
 * by mode only when each mode present reaches it; otherwise it is combined.
 * With $splitOutConsentedTraffic, consented rows are shown at any count and
 * anonymous rows keep the minimum and every suppression rule on their own.
 */
final class AnonymousBiViewSqlBuilder
{
    /**
     * Each column of an event cell, as read from an archived cell and from a
     * live event not yet archived (which counts once). A consented event is
     * one row in enhanced mode, never also an anonymous one. The hourly,
     * daily, rollup and coverage views all read events through these sources.
     */
    private const EVENT_CELL_SOURCES = [
        'website_token' => ['archived_events.website_token', 'events.website_token'],
        'event_hour' => ['archived_events.event_hour', 'events.created_at'],
        'event_name' => ['archived_events.event_name', 'events.event_name'],
        'page_path' => ['archived_events.page_path', 'events.url'],
        'referrer_channel' => ['archived_events.referrer_channel', "COALESCE(events.referrer, 'unknown')"],
        'device_class' => ['archived_events.device_class', 'events.device_class'],
        'viewport_bucket' => ['archived_events.viewport_bucket', 'events.viewport_bucket'],
        'privacy_mode' => ['archived_events.privacy_mode', 'events.privacy_mode'],
        'event_count' => ['archived_events.event_count', '1'],
    ];
    private const DAILY_DIMENSIONS = ['website_token', 'event_day', 'event_name', 'page_group', 'referrer_channel', 'device_class'];

    private ?bool $shifts = null;
    private ?ReportingTimeSql $timeSql = null;

    /**
     * @param array<string, array{name: string, members: list<string>}> $websiteGroups
     */
    public function __construct(
        private readonly AbstractPlatform $platform,
        private readonly string $reportingTimezone = ReportingTimezone::DEFAULT,
        private readonly ?string $websiteGroupColumn = null,
        private readonly array $websiteGroups = [],
        private readonly bool $splitOutConsentedTraffic = false,
    ) {
        if ($this->reportingTimezone !== ReportingTimezone::DEFAULT) {
            ReportingTimezone::validate($this->reportingTimezone);
        }
        if ($this->websiteGroupColumn !== null && $this->websiteGroupColumn !== '') {
            self::assertValidColumnName($this->websiteGroupColumn);
            self::validateWebsiteGroups($this->websiteGroups);
        }
    }

    public function dropViewIfExistsSql(string $viewName): string
    {
        if ($this->platform instanceof SQLServerPlatform) {
            return sprintf("IF OBJECT_ID('%1\$s', 'V') IS NOT NULL DROP VIEW %1\$s", $viewName);
        }

        return sprintf('DROP VIEW IF EXISTS %s', $viewName);
    }

    public function eventViewSql(int $minimumCellCount): string
    {
        $dimensions = ['website_token', 'event_hour', 'event_name', 'page_path', 'referrer_channel', 'device_class', 'viewport_bucket'];

        return "CREATE VIEW bi_anonymous_events_v1 AS\n"
            .$this->hourlyCellsSql(
                'event_counts',
                $this->completedHourPredicate('archived_events.event_hour'),
                $this->completedHourPredicate('events.created_at'),
                $this->shiftsTime(),
            )
            .$this->consentModeRowsSql('event_counts', $dimensions, $this->pooledSql('event_counts', $minimumCellCount))
            .$this->releasedRowsSql('event_counts_rows', $dimensions, $this->rowReleasedSql('event_counts_rows', $minimumCellCount));
    }

    public function goalViewSql(int $minimumCellCount): string
    {
        $dimensions = ['website_token', 'event_day', 'goal_event'];

        return sprintf(<<<'SQL'
CREATE VIEW bi_anonymous_goals_v1 AS
WITH combined_goal_cells AS (
    SELECT website_token, event_day, goal_event, privacy_mode, event_count
    FROM analytics_archive_goals archived_goals
    WHERE %1$s
    UNION ALL
    SELECT events.website_token, %2$s AS event_day, events.goal_event, events.privacy_mode, 1 AS event_count
    FROM events
    WHERE events.archived_at IS NULL
      AND events.goal_event IS NOT NULL
      AND %3$s
),
goal_counts AS (
    SELECT website_token, event_day, goal_event, %4$s
    FROM combined_goal_cells
    GROUP BY website_token, event_day, goal_event
)
SQL, $this->completedDayPredicate('archived_goals.event_day'), $this->eventDayExpression('events.created_at'), $this->completedDayPredicate('events.created_at'), self::modeSumsSql())
            .$this->consentModeRowsSql('goal_counts', $dimensions, $this->pooledSql('goal_counts', $minimumCellCount))
            .$this->releasedRowsSql('goal_counts_rows', $dimensions, $this->rowReleasedSql('goal_counts_rows', $minimumCellCount));
    }

    /**
     * Countries and continents per completed UTC day. Small areas pool into country:other and
     * continent:other on cell totals, or on anonymous counts alone when consented rows skip
     * the minimum: every consented area is then a row of its own.
     */
    public function geoViewSql(int $geoMinimumCellCount): string
    {
        $skip = $this->splitOutConsentedTraffic;
        $disclosed = $skip ? "SUM(CASE WHEN combined_geo_cells.privacy_mode = 'anonymous' THEN combined_geo_cells.event_count ELSE 0 END)"
            : 'SUM(combined_geo_cells.event_count)';
        [$count, $enhanced] = $skip ? ['anonymous_count', '0'] : ['event_count', 'consented_count'];
        $geoLevel = "CASE WHEN combined_geo_cells.geo_area LIKE 'country:%' THEN 'country' ELSE 'continent' END";
        $dimensions = ['website_token', 'event_day', 'event_name', 'geo_area'];
        $sql = sprintf(<<<'SQL'
CREATE VIEW bi_anonymous_geo_events_v1 AS
WITH combined_geo_cells AS (
    SELECT website_token, event_day, event_name, geo_area, privacy_mode, event_count
    FROM analytics_archive_geo_events archived_geo
    WHERE (archived_geo.geo_area LIKE 'country:__' OR archived_geo.geo_area LIKE 'continent:__')
      AND %1$s
    UNION ALL
    SELECT events.website_token, %2$s AS event_day, events.event_name, events.geo_area, events.privacy_mode, 1 AS event_count
    FROM events
    WHERE events.archived_at IS NULL
      AND (events.geo_area LIKE 'country:__' OR events.geo_area LIKE 'continent:__')
      AND %3$s
),
geo_counts AS (
    SELECT
        website_token, event_day, event_name, %5$s AS geo_level, geo_area,
        %6$s,
        %7$s AS disclosed_count,
        %4$d AS minimum_cell_count
    FROM combined_geo_cells
    GROUP BY website_token, event_day, event_name, %5$s, geo_area
),
ranked_geo_counts AS (
    SELECT
        geo_counts.*,
        SUM(CASE WHEN disclosed_count < minimum_cell_count THEN 1 ELSE 0 END)
            OVER (PARTITION BY website_token, event_day, event_name, geo_level) AS primary_suppressed_count,
        ROW_NUMBER() OVER (
            PARTITION BY website_token, event_day, event_name, geo_level
            ORDER BY CASE WHEN disclosed_count >= minimum_cell_count THEN 0 ELSE 1 END, disclosed_count, geo_area
        ) AS visible_rank
    FROM geo_counts
    WHERE disclosed_count > 0
),
classified_geo_counts AS (
    SELECT
        ranked_geo_counts.*,
        CASE
            WHEN disclosed_count < minimum_cell_count THEN 1
            WHEN primary_suppressed_count = 1 AND visible_rank = 1 THEN 1
            ELSE 0
        END AS pool_in_other
    FROM ranked_geo_counts
),
released_geo AS (
    SELECT website_token, event_day, event_name, geo_area, %8$s AS event_count, anonymous_count, %9$s AS consented_count
    FROM classified_geo_counts
    WHERE disclosed_count >= minimum_cell_count AND pool_in_other = 0
    UNION ALL
    SELECT
        website_token, event_day, event_name,
        CASE WHEN geo_level = 'country' THEN 'country:other' ELSE 'continent:other' END AS geo_area,
        SUM(%8$s) AS event_count, SUM(anonymous_count) AS anonymous_count, SUM(%9$s) AS consented_count
    FROM classified_geo_counts
    WHERE pool_in_other = 1
    GROUP BY website_token, event_day, event_name, geo_level, minimum_cell_count
    HAVING SUM(disclosed_count) >= minimum_cell_count
)
SQL, $this->completedDayPredicate('archived_geo.event_day'), $this->eventDayExpression('events.created_at'), $this->completedDayPredicate('events.created_at'), $geoMinimumCellCount, $geoLevel, self::modeSumsSql('combined_geo_cells.'), $disclosed, $count, $enhanced)
            .$this->consentModeRowsSql('released_geo', $dimensions, $this->pooledSql('released_geo', $geoMinimumCellCount))
            .$this->releasedRowsSql('released_geo_rows', $dimensions, '1 = 1');
        if (!$skip) {
            return $sql;
        }

        return $sql.sprintf(
            "\nUNION ALL\nSELECT\n    website_token,\n    event_day,\n    event_name,\n    geo_area,\n    consented_count AS event_count%s,"
            ."\n    %s AS consent_mode\nFROM geo_counts\nWHERE consented_count > 0",
            $this->websiteGroupSelect('website_token'),
            $this->label(ConsentMode::CONSENTED),
        );
    }

    /**
     * Completed days by page group, channel and device, released only when
     * they cannot reveal a count the hourly view withholds.
     *
     * The hourly cells inside each daily cell are rebuilt here exactly as bi_anonymous_events_v1
     * builds them, with the same threshold. A daily row is released when it reaches the threshold
     * and the part of it the hourly view withholds is either zero or at least the threshold, so
     * subtracting released hourly rows from a released daily row never yields a count below the
     * threshold. A daily cell splits by mode only when each mode, and the cell, pass that test.
     * The manager always regenerates both views with one threshold; they must never differ.
     *
     * @param list<array{pattern: string, group: string}> $pageGroups
     */
    public function dailyViewSql(int $minimumCellCount, array $pageGroups = []): string
    {
        return "CREATE VIEW bi_anonymous_daily_v1 AS\n".$this->dailyCellsSql($minimumCellCount, $pageGroups)
            .$this->releasedRowsSql('daily_cells_rows', self::DAILY_DIMENSIONS, $this->rowReleasedSql(
                'daily_cells_rows',
                $minimumCellCount,
                'daily_cells_rows.released_hourly_count',
            ));
    }

    /**
     * The daily rows, then the rows the daily view withholds rolled up through
     * coarser rows instead of dropped: devices pooled, then channels, then
     * pages (keeping the channel), then everything for the event and day. A
     * pooled value is "(other)": the part not shown in more detailed rows.
     * Pooled rows are combined, or anonymous when consented
     * traffic is split out (consented rows are then always in detailed rows).
     *
     * Every released row, at every level, reaches the threshold and contains
     * an hourly-withheld part that is zero or at least the threshold. Each
     * daily row lands in exactly one row, so rows never overlap, and any set
     * of rows minus the released hourly rows inside it leaves zero or at least
     * the threshold. The most detailed rows are exactly bi_anonymous_daily_v1.
     * Whatever is still below the threshold after the last level is dropped.
     *
     * @param list<array{pattern: string, group: string}> $pageGroups
     */
    public function rollupViewSql(int $minimumCellCount, array $pageGroups = []): string
    {
        $columns = implode(', ', self::DAILY_DIMENSIONS);
        // Each level keeps these dimensions; the rest are "(other)".
        $levels = [
            'level_page_channel' => [['page_group', 'referrer_channel'], 'page_channel'],
            'level_page' => [['page_group'], 'page'],
            'level_channel' => [['referrer_channel'], 'channel'],
            'level_day' => [[], 'day'],
        ];
        $pooledMode = $this->label($this->splitOutConsentedTraffic ? ConsentMode::ANONYMOUS : ConsentMode::COMBINED);
        // The group sums are computed in their own step and compared in the
        // next: MariaDB evaluates several window functions combined in one
        // boolean expression incorrectly, so no expression mixes them.
        $sql = "CREATE VIEW bi_anonymous_daily_rollup_v1 AS\n".$this->dailyCellsSql($minimumCellCount, $pageGroups)
            .sprintf(<<<'SQL'
,
level_full AS (
    SELECT
        %1$s, consent_mode, event_count,
        event_count - released_hourly_count AS withheld_hourly_count,
        CASE WHEN %2$s THEN 1 ELSE 0 END AS is_released
    FROM daily_cells_rows
)
SQL, $columns, $this->rowReleasedSql('daily_cells_rows', $minimumCellCount, 'daily_cells_rows.released_hourly_count'));
        $from = 'level_full';
        $released = [sprintf(
            "\nSELECT\n    %s,\n    event_count,\n    %s AS detail_level%s,\n    consent_mode\nFROM level_full\nWHERE is_released = 1",
            $columns,
            $this->label('page_channel_device'),
            $this->websiteGroupSelect('website_token'),
        )];
        foreach ($levels as $name => [$kept, $label]) {
            $partition = implode(', ', ['website_token', 'event_day', 'event_name', ...$kept]);
            $sql .= sprintf(<<<'SQL'
,
%1$s_sums AS (
    SELECT
        %5$s, event_count, withheld_hourly_count,
        SUM(event_count) OVER (PARTITION BY %3$s) AS group_count,
        SUM(withheld_hourly_count) OVER (PARTITION BY %3$s) AS group_withheld_count
    FROM %2$s
    WHERE is_released = 0
),
%1$s AS (
    SELECT
        %5$s, event_count, withheld_hourly_count,
        CASE
            WHEN group_count >= %4$d
             AND (group_withheld_count = 0 OR group_withheld_count >= %4$d)
            THEN 1 ELSE 0
        END AS is_released
    FROM %1$s_sums
)
SQL, $name, $from, $partition, $minimumCellCount, $columns);
            $dimensions = array_map(
                static fn (string $column): string => in_array($column, $kept, true) ? $column : "'(other)' AS ".$column,
                ['page_group', 'referrer_channel', 'device_class'],
            );
            $released[] = sprintf(
                "\nSELECT\n    website_token,\n    event_day,\n    event_name,\n    %s,\n    SUM(event_count) AS event_count,"
                ."\n    %s AS detail_level%s,\n    %s AS consent_mode\nFROM %s\nWHERE is_released = 1\nGROUP BY %s",
                implode(",\n    ", $dimensions),
                $this->label($label),
                $this->websiteGroupSelect('website_token'),
                $pooledMode,
                $name,
                $partition,
            );
            $from = $name;
        }

        return $sql."\n".implode("\nUNION ALL", $released);
    }

    /**
     * For each website and completed day with at least the threshold of events, anonymous and
     * consented, the share each event view releases, as a band: an exact share would reveal
     * the day's total and so the withheld remainder. It reads the published views, so it
     * reports exactly what they release, and is created after them.
     */
    public function coverageViewSql(int $minimumCellCount): string
    {
        return "CREATE VIEW bi_anonymous_coverage_v1 AS\n"
            .$this->combinedEventCellsSql(
                $this->eventCellColumns('website_token', 'event_hour', 'event_count'),
                $this->reportingDayPredicate('archived_events.event_hour'),
                $this->reportingDayPredicate('events.created_at'),
            )
            .sprintf(<<<'SQL'
,
day_totals AS (
    SELECT website_token, %1$s AS event_day, SUM(event_count) AS total_count
    FROM combined_event_cells
    GROUP BY website_token, %1$s
),
view_names AS (
    SELECT 1 AS view_id, %5$s AS view_name
    UNION ALL
    SELECT 2 AS view_id, %6$s AS view_name
    UNION ALL
    SELECT 3 AS view_id, %7$s AS view_name
),
released AS (
    SELECT 1 AS view_id, website_token, %2$s AS event_day, SUM(event_count) AS released_count
    FROM bi_anonymous_events_v1
    WHERE %3$s
    GROUP BY website_token, %2$s
    UNION ALL
    SELECT 2 AS view_id, website_token, event_day, SUM(event_count) AS released_count
    FROM bi_anonymous_daily_v1
    GROUP BY website_token, event_day
    UNION ALL
    SELECT 3 AS view_id, website_token, event_day, SUM(event_count) AS released_count
    FROM bi_anonymous_daily_rollup_v1
    GROUP BY website_token, event_day
)
SELECT
    day_totals.website_token, day_totals.event_day, view_names.view_name,
    CASE
        WHEN COALESCE(released.released_count, 0) * 10 >= day_totals.total_count * 9 THEN %8$s
        WHEN COALESCE(released.released_count, 0) * 2 >= day_totals.total_count THEN %9$s
        WHEN COALESCE(released.released_count, 0) * 10 >= day_totals.total_count THEN %10$s
        ELSE %11$s
    END AS coverage_band%12$s
FROM day_totals
CROSS JOIN view_names
LEFT JOIN released
    ON released.website_token = day_totals.website_token
   AND released.event_day = day_totals.event_day
   AND released.view_id = view_names.view_id
WHERE day_totals.total_count >= %4$d
SQL,
            $this->reportingDayExpression('event_hour'),
            $this->shiftsTime()
                ? $this->timeSql()->localDayExpression('bi_anonymous_events_v1.event_hour')
                : $this->eventDayExpression('bi_anonymous_events_v1.event_hour'),
            $this->shiftsTime()
                ? $this->timeSql()->completedLocalDayPredicate('bi_anonymous_events_v1.event_hour')
                : $this->completedDayPredicate('bi_anonymous_events_v1.event_hour'),
            $minimumCellCount,
            $this->label('bi_anonymous_events_v1'),
            $this->label('bi_anonymous_daily_v1'),
            $this->label('bi_anonymous_daily_rollup_v1'),
            $this->label('90-100'),
            $this->label('50-90'),
            $this->label('10-50'),
            $this->label('0-10'),
            $this->websiteGroupSelect('day_totals.website_token'),
        );
    }

    /**
     * A string literal for a column whose values are all literals. MySQL and
     * MariaDB give literals stored in a view the character set's default
     * collation, which can differ from a client's connection collation (MySQL
     * 8's utf8mb4_0900_ai_ci against PHP's utf8mb4_general_ci), and comparing
     * the two fails with "Illegal mix of collations". An explicit collation,
     * the one Doctrine gives the tables, makes such filters work for anyone.
     */
    private function label(string $value): string
    {
        $literal = $this->platform->quoteStringLiteral($value);

        return $this->platform instanceof AbstractMySQLPlatform ? $literal.' COLLATE utf8mb4_unicode_ci' : $literal;
    }

    /**
     * The shared CTEs of the daily views, from the WITH clause through
     * daily_cells_rows: the hourly cells rebuilt exactly as
     * bi_anonymous_events_v1 builds them, with the part of each mode the
     * hourly view releases, mapped to page groups, summed by completed day and
     * split by consent mode.
     *
     * @param list<array{pattern: string, group: string}> $pageGroups
     */
    private function dailyCellsSql(int $minimumCellCount, array $pageGroups): string
    {
        $enhancedReleased = $this->splitOutConsentedTraffic ? '1 = 1' : self::hourlyCellReleased('consented_count', $minimumCellCount);
        $dimensions = implode(', ', self::DAILY_DIMENSIONS);

        return $this->hourlyCellsSql(
            'hourly_cells',
            $this->reportingDayPredicate('archived_events.event_hour'),
            $this->reportingDayPredicate('events.created_at'),
        )
            .sprintf(<<<'SQL'
,
grouped_cells AS (
    SELECT
        website_token, %1$s AS event_day, event_name, %2$s AS page_group, referrer_channel, device_class,
        event_count, anonymous_count, consented_count,
        CASE WHEN %3$s = 0 AND %4$s THEN anonymous_count ELSE 0 END AS released_anonymous_count,
        CASE WHEN %3$s = 0 AND %5$s THEN consented_count ELSE 0 END AS released_consented_count,
        CASE WHEN %3$s = 1 AND %6$s THEN event_count ELSE 0 END AS released_pooled_count
    FROM hourly_cells
),
daily_cells AS (
    SELECT
        %7$s,
        SUM(event_count) AS event_count, SUM(anonymous_count) AS anonymous_count, SUM(consented_count) AS consented_count,
        SUM(released_anonymous_count) AS released_anonymous_count, SUM(released_consented_count) AS released_consented_count,
        SUM(released_anonymous_count + released_consented_count + released_pooled_count) AS released_hourly_count
    FROM grouped_cells
    GROUP BY %7$s
)
SQL,
                $this->reportingDayExpression('event_hour'),
                $this->pageGroupExpression('page_path', $pageGroups),
                $this->pooledSql('hourly_cells', $minimumCellCount),
                self::hourlyCellReleased('anonymous_count', $minimumCellCount),
                $enhancedReleased,
                self::hourlyCellReleased('event_count', $minimumCellCount),
                $dimensions,
            )
            .$this->consentModeRowsSql('daily_cells', self::DAILY_DIMENSIONS, $this->pooledSql('daily_cells', $minimumCellCount, [
                'anonymous_count' => 'released_anonymous_count',
                'consented_count' => 'released_consented_count',
                'event_count' => 'released_hourly_count',
            ]), ['released_hourly_count' => ['released_anonymous_count', 'released_consented_count', 'released_hourly_count']]);
    }

    /**
     * The hourly event cells, from the WITH clause through the CTE named
     * $cells: events summed per stored UTC hour, event, page path, channel,
     * device and viewport, in total and per privacy mode.
     * bi_anonymous_events_v1 releases these cells and the daily views account
     * for the ones it withholds, so both build them here and cannot drift.
     *
     * With $localHourLabel, event_hour is the hour in the reporting timezone
     * and utc_hour the stored hour. Cells are still grouped by the stored
     * hour, so two UTC hours that share a local label after a daylight-saving
     * fallback stay separate cells and the threshold applies to each.
     */
    private function hourlyCellsSql(string $cells, string $archivePredicate, string $livePredicate, bool $localHourLabel = false): string
    {
        $columns = $this->eventCellSources();
        if ($localHourLabel) {
            [$archived, $live] = $columns['event_hour'];
            $columns = [
                'website_token' => $columns['website_token'],
                'utc_hour' => [$archived, $live],
                'event_hour' => [$this->timeSql()->hourLabel($archived), $this->timeSql()->hourLabel($live)],
            ] + $columns;
        }
        $key = implode(",\n        ", array_diff(array_keys($columns), ['privacy_mode', 'event_count']));
        $sums = self::modeSumsSql();

        return $this->combinedEventCellsSql($columns, $archivePredicate, $livePredicate).<<<SQL
,
{$cells} AS (
    SELECT
        {$key},
        {$sums}
    FROM combined_event_cells
    GROUP BY
        {$key}
)
SQL;
    }

    /**
     * Whether the hourly view releases a cell with this count. The daily
     * views use the same test to work out the part of each day the hourly
     * view already shows.
     */
    private static function hourlyCellReleased(string $count, int $minimumCellCount): string
    {
        return sprintf('%s >= %d', $count, $minimumCellCount);
    }

    /** event_count, anonymous_count and consented_count summed from rows. */
    private static function modeSumsSql(string $prefix = ''): string
    {
        return sprintf(
            "SUM(%1\$sevent_count) AS event_count,\n        SUM(CASE WHEN %1\$sprivacy_mode = 'anonymous' THEN %1\$sevent_count ELSE 0 END) AS anonymous_count,"
            ."\n        SUM(CASE WHEN %1\$sprivacy_mode = 'enhanced' THEN %1\$sevent_count ELSE 0 END) AS consented_count",
            $prefix,
        );
    }

    /**
     * 1 when a cell is one pooled row, 0 when it splits by mode: it holds one mode, or each mode
     * reaches the minimum and, for each count => released pair, the part the hourly view
     * withholds is zero or at least the minimum. Every cell splits when consented rows skip it.
     *
     * @param array<string, string> $complements count column => released column
     */
    private function pooledSql(string $cells, int $minimumCellCount, array $complements = []): string
    {
        if ($this->splitOutConsentedTraffic) {
            return '0';
        }
        $tests = [
            self::hourlyCellReleased($cells.'.anonymous_count', $minimumCellCount),
            self::hourlyCellReleased($cells.'.consented_count', $minimumCellCount),
        ];
        foreach ($complements as $count => $released) {
            $tests[] = sprintf('(%1$s.%2$s = %1$s.%3$s OR %1$s.%2$s - %1$s.%3$s >= %4$d)', $cells, $count, $released, $minimumCellCount);
        }

        return sprintf(
            'CASE WHEN %1$s.anonymous_count = 0 OR %1$s.consented_count = 0 OR (%2$s) THEN 0 ELSE 1 END',
            $cells,
            implode(' AND ', $tests),
        );
    }

    /**
     * The consent_modes and {$cells}_rows CTEs: each cell as one row per mode it holds, or as
     * one combined row when $pooled is 1. Each measure lists its column per
     * mode: [anonymous, consented, pooled].
     *
     * @param list<string> $dimensions
     * @param array<string, array{string, string, string}> $measures
     */
    private function consentModeRowsSql(string $cells, array $dimensions, string $pooled, array $measures = []): string
    {
        $measures = ['event_count' => ['anonymous_count', 'consented_count', 'event_count']] + $measures;
        $columns = array_map(static fn (string $column): string => $cells.'.'.$column, $dimensions);
        $columns[] = 'consent_modes.consent_mode';
        foreach ($measures as $name => [$anonymous, $consented, $all]) {
            $columns[] = sprintf(
                "CASE consent_modes.consent_mode WHEN 'anonymous' THEN %1\$s.%2\$s WHEN 'consented' THEN %1\$s.%3\$s ELSE %1\$s.%4\$s END AS %5\$s",
                $cells,
                $anonymous,
                $consented,
                $all,
                $name,
            );
        }

        return sprintf(<<<'SQL'
,
consent_modes AS (
    SELECT %1$s AS consent_mode UNION ALL SELECT %2$s UNION ALL SELECT %3$s
),
%4$s_rows AS (
    SELECT
        %5$s
    FROM %4$s
    CROSS JOIN consent_modes
    WHERE CASE consent_modes.consent_mode WHEN 'combined' THEN %6$s ELSE 1 - (%6$s) END = 1
      AND CASE consent_modes.consent_mode WHEN 'anonymous' THEN %4$s.anonymous_count WHEN 'consented' THEN %4$s.consented_count ELSE %4$s.event_count END > 0
)
SQL, $this->label(ConsentMode::ANONYMOUS), $this->label(ConsentMode::CONSENTED), $this->label(ConsentMode::COMBINED), $cells, implode(",\n        ", $columns), $pooled);
    }

    /**
     * Whether a row is released: it reaches the minimum and, with $released, the part the hourly
     * view withholds is zero or at least the minimum. Consented rows pass when split out.
     */
    private function rowReleasedSql(string $rows, int $minimumCellCount, ?string $released = null): string
    {
        $test = self::hourlyCellReleased($rows.'.event_count', $minimumCellCount);
        if ($released !== null) {
            $test .= sprintf(' AND (%1$s.event_count = %2$s OR %1$s.event_count - %2$s >= %3$d)', $rows, $released, $minimumCellCount);
        }

        return $this->splitOutConsentedTraffic ? sprintf("(%s.consent_mode = 'consented' OR (%s))", $rows, $test) : $test;
    }

    /**
     * A view's final SELECT; consent_mode comes last so Postgres can add it to a view in place.
     *
     * @param list<string> $dimensions
     */
    private function releasedRowsSql(string $rows, array $dimensions, string $released): string
    {
        $columns = array_map(static fn (string $column): string => $rows.'.'.$column, [...$dimensions, 'event_count']);

        return sprintf(
            "\nSELECT\n    %s%s,\n    %s.consent_mode\nFROM %s\nWHERE %s",
            implode(",\n    ", $columns),
            $this->websiteGroupSelect($rows.'.website_token'),
            $rows,
            $rows,
            $released,
        );
    }

    /**
     * The combined_event_cells CTE that opens the WITH clause: archived cells
     * and live events not yet archived, one row per archived cell or live
     * event, in both privacy modes. An enhanced row counts only when its page
     * path and channel are as coarse as an anonymous row's: older or imported
     * consented rows can hold a full URL or referrer, which no view releases.
     *
     * @param array<string, array{string, string}> $columns output column => [archived, live] expression
     */
    private function combinedEventCellsSql(array $columns, string $archivePredicate, string $livePredicate): string
    {
        $select = static function (string $table, int $side) use ($columns): string {
            $items = [];
            foreach ($columns as $column => $sources) {
                $items[] = $sources[$side] === $table.'.'.$column ? $sources[$side] : $sources[$side].' AS '.$column;
            }

            return implode(",\n        ", $items);
        };
        $archived = $select('archived_events', 0);
        $live = $select('events', 1);
        $archivedCoarse = self::countedPrivacyMode('archived_events', 'archived_events.page_path', 'archived_events.referrer_channel');
        $liveCoarse = self::countedPrivacyMode('events', 'events.url', "COALESCE(events.referrer, 'unknown')");

        return <<<SQL
WITH combined_event_cells AS (
    SELECT
        {$archived}
    FROM analytics_archive_events archived_events
    WHERE {$archivedCoarse}
      AND {$archivePredicate}
    UNION ALL
    SELECT
        {$live}
    FROM events
    WHERE events.archived_at IS NULL
      AND {$liveCoarse}
      AND {$livePredicate}
)
SQL;
    }

    /** Anonymous rows, and enhanced rows whose path and channel are coarse. */
    private static function countedPrivacyMode(string $table, string $path, string $channel): string
    {
        $channels = "'".implode("', '", PrivacySanitizer::REFERRER_CHANNELS)."'";

        return sprintf(
            "(%1\$s.privacy_mode = 'anonymous' OR (%1\$s.privacy_mode = 'enhanced' AND %2\$s LIKE '/%%'"
            ." AND %2\$s NOT LIKE '%%?%%' AND %2\$s NOT LIKE '%%#%%' AND %3\$s IN (%4\$s)))",
            $table,
            $path,
            $channel,
            $channels,
        );
    }

    /**
     * EVENT_CELL_SOURCES with a live event's time as the start of its UTC
     * hour: anonymous events are stored on the hour, enhanced ones at the
     * exact time, and a cell is one hour.
     *
     * @return array<string, array{string, string}>
     */
    private function eventCellSources(): array
    {
        $sources = self::EVENT_CELL_SOURCES;
        $sources['event_hour'][1] = $this->hourStartExpression('events.created_at');

        return $sources;
    }

    /**
     * The named columns of eventCellSources(), in the order given.
     *
     * @return array<string, array{string, string}>
     */
    private function eventCellColumns(string ...$names): array
    {
        $sources = $this->eventCellSources();

        return array_map(static fn (string $name): array => $sources[$name], array_combine($names, $names));
    }

    /**
     * A CASE expression mapping a sanitized path to its page group, the path
     * itself when no rule matches. Patterns are validated by BiPageGroups;
     * literals are LIKE-escaped with "!" and quoted for the platform.
     *
     * @param list<array{pattern: string, group: string}> $pageGroups
     */
    public function pageGroupExpression(string $column, array $pageGroups): string
    {
        if ($pageGroups === []) {
            return $column;
        }

        $cases = [];
        foreach (BiPageGroups::validate($pageGroups) as $rule) {
            $cases[] = sprintf('WHEN %s THEN %s', $this->pageGroupCondition($column, $rule['pattern']), $this->platform->quoteStringLiteral($rule['group']));
        }

        return "CASE\n            ".implode("\n            ", $cases)."\n            ELSE ".$column."\n        END";
    }

    /**
     * A CASE expression mapping a website token column to its group's display
     * name from config/website-scopes.yaml, or "(ungrouped)" when the website
     * belongs to no group.
     *
     * @param array<string, array{name: string, members: list<string>}>|null $websiteGroups
     */
    public function websiteGroupExpression(string $column, ?array $websiteGroups = null): string
    {
        $groups = self::validateWebsiteGroups($websiteGroups ?? $this->websiteGroups);
        $fallback = $this->label(CustomDataSettings::UNGROUPED_WEBSITE_GROUP);
        $cases = [];
        foreach ($groups as $group) {
            if ($group['members'] === []) {
                continue;
            }
            $tokens = array_map($this->platform->quoteStringLiteral(...), $group['members']);
            $condition = count($tokens) === 1
                ? sprintf('%s = %s', $column, $tokens[0])
                : sprintf('%s IN (%s)', $column, implode(', ', $tokens));
            $cases[] = sprintf('WHEN %s THEN %s', $condition, $this->label($group['name']));
        }
        if ($cases === []) {
            return $this->platform instanceof PostgreSQLPlatform ? sprintf('CAST(%s AS text)', $fallback) : $fallback;
        }

        return "CASE\n            ".implode("\n            ", $cases)."\n            ELSE ".$fallback."\n        END";
    }

    private function websiteGroupSelect(string $tokenColumn): string
    {
        if ($this->websiteGroupColumn === null || $this->websiteGroupColumn === '') {
            return '';
        }

        return ",\n    ".$this->websiteGroupExpression($tokenColumn).' AS '.$this->websiteGroupColumn;
    }

    /**
     * @param array<mixed> $websiteGroups
     *
     * @return list<array{name: string, members: list<string>}>
     */
    private static function validateWebsiteGroups(array $websiteGroups): array
    {
        if (count($websiteGroups) > WebsiteScopeCatalog::MAX_GROUPS) {
            throw new \InvalidArgumentException('At most '.WebsiteScopeCatalog::MAX_GROUPS.' website groups can be compiled into a view.');
        }
        $validated = [];
        $seenTokens = [];
        foreach ($websiteGroups as $group) {
            if (!is_array($group) || !is_string($group['name'] ?? null) || !is_array($group['members'] ?? null)) {
                throw new \InvalidArgumentException('Each website group must provide a name and a list of member tokens.');
            }
            $name = trim($group['name']);
            if ($name === '' || strlen($name) > WebsiteScopeCatalog::MAX_NAME || preg_match('/\p{C}/u', $name) === 1) {
                throw new \InvalidArgumentException('A website group name must be 1 to '.WebsiteScopeCatalog::MAX_NAME.' characters without control characters.');
            }
            $members = $group['members'];
            if (($members !== [] && !array_is_list($members)) || count($members) > WebsiteScopeCatalog::MAX_MEMBERS) {
                throw new \InvalidArgumentException('A website group membership list is not valid.');
            }
            $tokens = [];
            foreach ($members as $token) {
                if (!is_string($token) || $token === '' || strlen($token) > 191 || preg_match('/\s/', $token) === 1 || isset($seenTokens[$token])) {
                    throw new \InvalidArgumentException('Each website token in a group must be valid and belong to at most one group.');
                }
                $seenTokens[$token] = true;
                $tokens[] = $token;
            }
            $validated[] = ['name' => $name, 'members' => $tokens];
        }

        return $validated;
    }

    private static function assertValidColumnName(string $column): void
    {
        if (preg_match('/^[a-z][a-z0-9_]{0,62}$/D', $column) !== 1
            || in_array($column, CustomDataSettings::RESERVED_COLUMNS, true)) {
            throw new \InvalidArgumentException('The website group reporting column must be a lowercase SQL identifier (up to 63 characters) and cannot use a built-in column name.');
        }
    }

    private function pageGroupCondition(string $column, string $pattern): string
    {
        [$prefix, $last] = BiPageGroups::split($pattern);
        $literal = fn (string $value): string => $this->platform->quoteStringLiteral($value);
        $like = fn (string $value): string => $literal($value)." ESCAPE '!'";

        if ($last === '**') {
            return sprintf('(%1$s = %2$s OR %1$s LIKE %3$s)', $column, $literal(rtrim($prefix, '/')), $like(self::likeEscape($prefix).'%'));
        }
        if (!str_contains($last, '*')) {
            return sprintf('%s = %s', $column, $literal($pattern));
        }

        $segment = implode('%', array_map(self::likeEscape(...), explode('*', $last)));

        return sprintf(
            '(%1$s LIKE %2$s AND %1$s NOT LIKE %3$s)',
            $column,
            $like(self::likeEscape($prefix).$segment),
            $like(self::likeEscape($prefix).'%/%'),
        );
    }

    private static function likeEscape(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    /**
     * Completed day in the reporting timezone. UTC keeps the original predicate
     * so an unset timezone does not change the view SQL.
     */
    private function reportingDayPredicate(string $column): string
    {
        return $this->shiftsTime()
            ? $this->timeSql()->completedReportingDayPredicate($column)
            : $this->completedDayPredicate($column);
    }

    /** Local date of a stored UTC hour. The plain date cast when the zone is UTC. */
    private function reportingDayExpression(string $column): string
    {
        return $this->shiftsTime()
            ? $this->timeSql()->dayOfUtcHour($column)
            : $this->eventDayExpression($column);
    }

    private function shiftsTime(): bool
    {
        return $this->shifts ??= !ReportingTimezone::isIdentity($this->reportingTimezone);
    }

    private function timeSql(): ReportingTimeSql
    {
        return $this->timeSql ??= new ReportingTimeSql($this->platform, $this->reportingTimezone);
    }

    /** The start of the UTC hour a stored time falls in, typed as the stored column. */
    private function hourStartExpression(string $column): string
    {
        return match (true) {
            $this->platform instanceof AbstractMySQLPlatform =>
                sprintf("CAST(DATE_FORMAT(%s, '%%Y-%%m-%%d %%H:00:00') AS DATETIME)", $column),
            $this->platform instanceof PostgreSQLPlatform =>
                sprintf("CAST(date_trunc('hour', %s) AS timestamp(0) without time zone)", $column),
            $this->platform instanceof SQLServerPlatform =>
                sprintf('CAST(DATEADD(hour, DATEDIFF(hour, 0, %s), 0) AS datetime2(6))', $column),
            $this->platform instanceof SQLitePlatform =>
                sprintf("strftime('%%Y-%%m-%%d %%H:00:00', %s)", $column),
            default => $column,
        };
    }

    private function completedHourPredicate(string $column): string
    {
        return match (true) {
            $this->platform instanceof AbstractMySQLPlatform =>
                sprintf("%s < DATE_FORMAT(UTC_TIMESTAMP(), '%%Y-%%m-%%d %%H:00:00')", $column),
            $this->platform instanceof PostgreSQLPlatform =>
                sprintf("%s < date_trunc('hour', CURRENT_TIMESTAMP AT TIME ZONE 'UTC')", $column),
            $this->platform instanceof SQLServerPlatform =>
                sprintf('%s < DATEADD(hour, DATEDIFF(hour, 0, SYSUTCDATETIME()), 0)', $column),
            $this->platform instanceof SQLitePlatform =>
                sprintf("%s < strftime('%%Y-%%m-%%d %%H:00:00', 'now')", $column),
            default => '1 = 0',
        };
    }

    private function completedDayPredicate(string $column): string
    {
        return match (true) {
            $this->platform instanceof AbstractMySQLPlatform =>
                sprintf('%s < UTC_DATE()', $column),
            $this->platform instanceof PostgreSQLPlatform =>
                sprintf("%s < CAST(CURRENT_TIMESTAMP AT TIME ZONE 'UTC' AS date)", $column),
            $this->platform instanceof SQLServerPlatform =>
                sprintf('%s < CAST(SYSUTCDATETIME() AS date)', $column),
            $this->platform instanceof SQLitePlatform =>
                sprintf("%s < date('now')", $column),
            default => '1 = 0',
        };
    }

    private function eventDayExpression(string $column): string
    {
        return match (true) {
            $this->platform instanceof AbstractMySQLPlatform,
            $this->platform instanceof PostgreSQLPlatform,
            $this->platform instanceof SQLServerPlatform => sprintf('CAST(%s AS date)', $column),
            $this->platform instanceof SQLitePlatform => sprintf('date(%s)', $column),
            default => 'NULL',
        };
    }
}
