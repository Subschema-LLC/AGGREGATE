<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Valid values for events.tracking_source and analytics_archive_events.tracking_source.
 *
 * Set exclusively by Aggregate (never from a browser payload): "tracker" for
 * events sent to the collection endpoint, and "log" for requests imported from
 * a server or CDN access log.
 */
final class TrackingSource
{
    public const TRACKER = 'tracker';
    public const LOG = 'log';

    /** @var list<string> */
    public const ALL = [
        self::TRACKER,
        self::LOG,
    ];

    public static function isValid(string $value): bool
    {
        return in_array($value, self::ALL, true);
    }

    public static function assertValid(string $value): void
    {
        if (!self::isValid($value)) {
            throw new \InvalidArgumentException('Tracking source must be tracker or log.');
        }
    }
}
