<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/**
 * One line a site's MCP server sends: a JSON object with kind, outcome, app and
 * either name or page. A line with any other field is refused whole, so that a
 * sender which adds a tool's inputs by mistake is told, and nothing of it is kept.
 */
final class ActivityLine
{
    private const FIELDS = ['kind', 'name', 'page', 'app', 'outcome'];
    private const MAX_BYTES = 4096;

    public static function read(string $line): Activity|SkippedLine
    {
        $row = strlen($line) <= self::MAX_BYTES ? json_decode($line, true, 4) : null;
        if (!is_array($row) || $row === [] || array_is_list($row)) {
            return SkippedLine::Malformed;
        }
        if (array_diff(array_keys($row), self::FIELDS) !== []) {
            return SkippedLine::UnknownField;
        }
        // A sender without an app name may say null instead of leaving it out.
        $row = array_filter($row, static fn (mixed $value): bool => $value !== null);
        if ($row !== array_filter($row, is_string(...))) {
            return SkippedLine::Malformed;
        }
        $kind = ActivityKind::tryFrom($row['kind'] ?? '');
        $outcome = ActivityOutcome::tryFrom($row['outcome'] ?? '');
        if ($kind === null || $outcome === null) {
            return SkippedLine::Malformed;
        }

        return self::activity($kind, $row, $outcome) ?? SkippedLine::Malformed;
    }

    /** @param array<string, string> $row */
    private static function activity(
        ActivityKind $kind,
        array $row,
        ActivityOutcome $outcome,
    ): ?Activity {
        $app = $row['app'] ?? null;
        $name = $row['name'] ?? null;
        $page = $row['page'] ?? null;

        return match (true) {
            $kind === ActivityKind::Discovery => $name === null && $page === null
                ? Activity::discovery($app, $outcome)
                : null,
            $page !== null => $kind === ActivityKind::ContentRead && $name === null
                ? Activity::ofPage($page, $app, $outcome)
                : null,
            $name !== null => Activity::named($kind, $name, $app, $outcome),
            default => null,
        };
    }
}
