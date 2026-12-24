<?php

declare(strict_types=1);

namespace App\Entities\DataModel;

/**
 * The built-in columns of the custom reporting views. FIRST always come first,
 * in this order. Views only ever gain columns at the end, so ADDED holds those
 * introduced later: a view created before one of them has it after its own
 * custom columns, and a new view has it right after FIRST.
 */
final class ReportingViewBuiltinColumns
{
    /** Column name => SELECT expression. */
    public const FIRST = [
        'id' => 'events.id',
        'website_token' => 'events.website_token',
        'event_name' => 'events.event_name',
        'page_path' => 'events.url AS page_path',
        'referrer_channel' => 'events.referrer AS referrer_channel',
        'privacy_mode' => 'events.privacy_mode',
        'device_class' => 'events.device_class',
        'viewport_bucket' => 'events.viewport_bucket',
        'geo_area' => 'events.geo_area',
        'goal_event' => 'events.goal_event',
        'created_at' => 'events.created_at',
        'archived_at' => 'events.archived_at',
    ];

    /** Text columns: name => SELECT expression without its alias. */
    public const ADDED = [
        'tracking_source' => 'events.tracking_source',
    ];

    /** Every built-in column, in the order a new view has them. */
    public const NAMES = [
        'id', 'website_token', 'event_name', 'page_path', 'referrer_channel',
        'privacy_mode', 'device_class', 'viewport_bucket', 'geo_area',
        'goal_event', 'created_at', 'archived_at', 'tracking_source',
    ];
}
