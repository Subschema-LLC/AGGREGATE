<?php

declare(strict_types=1);

namespace App\Entities\BiDisclosure;

/**
 * Pure SQL fragments shared by AnonymousBiViewSqlBuilder without touching any
 * database driver.
 */
final class BiViewSqlParts
{
    public static function hourlyCellReleased(string $count, int $minimumCellCount): string
    {
        return sprintf('%s >= %d', $count, $minimumCellCount);
    }

    /** event_count, anonymous_count and consented_count summed from rows. */
    public static function modeSumsSql(string $prefix = ''): string
    {
        return sprintf(
            "SUM(%1\$sevent_count) AS event_count,\n"
            ."        SUM(CASE WHEN %1\$sprivacy_mode = 'anonymous'"
            ." THEN %1\$sevent_count ELSE 0 END) AS anonymous_count,\n"
            ."        SUM(CASE WHEN %1\$sprivacy_mode = 'enhanced'"
            ." THEN %1\$sevent_count ELSE 0 END) AS consented_count",
            $prefix,
        );
    }

    /**
     * 1 when a cell is one pooled row, 0 when it splits by mode: it holds one
     * mode, or each mode reaches the minimum and, for each count => released
     * pair, the part the hourly view withholds is zero or at least the minimum.
     *
     * @param array<string, string> $complements count column => released column
     */
    public static function pooledSql(
        bool $splitOutConsentedTraffic,
        string $cells,
        int $minimumCellCount,
        array $complements = [],
    ): string {
        if ($splitOutConsentedTraffic) {
            return '0';
        }
        $tests = [
            self::hourlyCellReleased($cells.'.anonymous_count', $minimumCellCount),
            self::hourlyCellReleased($cells.'.consented_count', $minimumCellCount),
        ];
        foreach ($complements as $count => $released) {
            $tests[] = sprintf(
                '(%1$s.%2$s = %1$s.%3$s OR %1$s.%2$s - %1$s.%3$s >= %4$d)',
                $cells,
                $count,
                $released,
                $minimumCellCount,
            );
        }

        return sprintf(
            'CASE WHEN %1$s.anonymous_count = 0 OR %1$s.consented_count = 0'
            .' OR (%2$s) THEN 0 ELSE 1 END',
            $cells,
            implode(' AND ', $tests),
        );
    }

    /**
     * @param list<string> $channels
     */
    public static function countedPrivacyMode(
        string $table,
        string $path,
        string $channel,
        array $channels,
    ): string {
        $list = "'".implode("', '", $channels)."'";

        return sprintf(
            "(%1\$s.privacy_mode = 'anonymous' OR (%1\$s.privacy_mode = 'enhanced'"
            ." AND %2\$s LIKE '/%%' AND %2\$s NOT LIKE '%%?%%' AND %2\$s NOT LIKE '%%#%%'"
            ." AND %3\$s IN (%4\$s)))",
            $table,
            $path,
            $channel,
            $list,
        );
    }
}
