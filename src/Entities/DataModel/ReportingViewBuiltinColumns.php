<?php

declare(strict_types=1);

namespace App\Entities\DataModel;

/**
 * Pure SQL constants for the custom reporting views.
 */
final class ReportingViewBuiltinColumns
{
    public const NAMES = [
        'id', 'website_token', 'event_name', 'page_path', 'referrer_channel',
        'privacy_mode', 'tracking_source', 'device_class', 'viewport_bucket',
        'geo_area', 'goal_event', 'created_at', 'archived_at',
    ];

    /** The SELECT expressions of NAMES, in the same order. */
    public const SELECT = [
        'events.id',
        'events.website_token',
        'events.event_name',
        'events.url AS page_path',
        'events.referrer AS referrer_channel',
        'events.privacy_mode',
        'events.tracking_source',
        'events.device_class',
        'events.viewport_bucket',
        'events.geo_area',
        'events.goal_event',
        'events.created_at',
        'events.archived_at',
    ];
}
