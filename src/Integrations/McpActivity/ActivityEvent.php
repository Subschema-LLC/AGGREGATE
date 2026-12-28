<?php

declare(strict_types=1);

namespace App\Integrations\McpActivity;

use App\Entities\McpActivity\Activity;
use App\Entities\TrafficClass\TrackingSource;
use App\Entity\Event;

/**
 * The anonymous event one request to an MCP server becomes. The app and the
 * outcome go in custom_data, which the approved reporting views never show. The
 * device class is "bot", as for access-log rows: no person's device made it.
 */
final class ActivityEvent
{
    public static function from(
        string $websiteToken,
        Activity $activity,
        \DateTimeImmutable $hour,
    ): Event {
        $event = new Event();
        $event->setWebsiteToken($websiteToken)
            ->setEventName($activity->kind->eventName())
            ->setUrl(substr($activity->path, 0, 512))
            ->setReferrer('unknown')
            ->setPrivacyMode('anonymous')
            ->setTrackingSource(TrackingSource::MCP)
            ->setDeviceClass('bot')
            ->setViewportBucket('unknown')
            ->setCreatedAt($hour)
            ->setApprovedAnonymousCustomData([
                'mcp_app' => $activity->app,
                'mcp_outcome' => $activity->outcome->value,
            ]);

        return $event;
    }
}
