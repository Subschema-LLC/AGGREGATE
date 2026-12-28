<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Valid values for events.tracking_source and analytics_archive_events.tracking_source.
 *
 * Set exclusively by Aggregate (never by a sender's payload): "tracker" for
 * events sent to the collection endpoint, "log" for requests imported from a
 * server or CDN access log, and "mcp" for requests AI apps made to an MCP
 * server. One request can appear in more than one source, so counts of
 * different sources are never added together.
 */
final class TrackingSource
{
    public const TRACKER = 'tracker';
    public const LOG = 'log';
    public const MCP = 'mcp';

    /** @var list<string> */
    public const ALL = [
        self::TRACKER,
        self::LOG,
        self::MCP,
    ];

    public static function isValid(string $value): bool
    {
        return in_array($value, self::ALL, true);
    }

    public static function assertValid(string $value): void
    {
        if (!self::isValid($value)) {
            throw new \InvalidArgumentException('Tracking source must be tracker, log or mcp.');
        }
    }
}
