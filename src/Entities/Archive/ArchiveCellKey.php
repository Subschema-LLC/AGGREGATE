<?php

declare(strict_types=1);

namespace App\Entities\Archive;

/**
 * Pure cell-key and event-dimension helpers for hourly analytics archive rows.
 */
final class ArchiveCellKey
{
    private const UTC = 'UTC';

    /** @param array<string, mixed> $dimensions */
    public static function compute(string $dataset, array $dimensions): string
    {
        $canonical = [];
        foreach ($dimensions as $name => $value) {
            $canonical[$name] = $value instanceof \DateTimeInterface
                ? \DateTimeImmutable::createFromInterface($value)
                    ->setTimezone(new \DateTimeZone(self::UTC))
                    ->format('Y-m-d H:i:s')
                : $value;
        }

        return hash(
            'sha256',
            $dataset."\0".json_encode($canonical, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        );
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, mixed>
     */
    public static function eventDimensions(array $row, \DateTimeImmutable $eventHour): array
    {
        return [
            'website_token' => (string) $row['website_token'],
            'event_hour' => $eventHour,
            'privacy_mode' => (string) $row['privacy_mode'],
            'event_name' => (string) $row['event_name'],
            'page_path' => (string) $row['url'],
            'referrer_channel' => $row['referrer'] === null ? 'unknown' : (string) $row['referrer'],
            'device_class' => (string) $row['device_class'],
            'viewport_bucket' => (string) $row['viewport_bucket'],
            'tracking_source' => (string) ($row['tracking_source'] ?? 'tracker'),
        ];
    }

    public static function utcDateTime(mixed $value): \DateTimeImmutable
    {
        if ($value instanceof \DateTimeImmutable) {
            return $value->setTimezone(new \DateTimeZone(self::UTC));
        }
        if ($value instanceof \DateTimeInterface) {
            return \DateTimeImmutable::createFromInterface($value)
                ->setTimezone(new \DateTimeZone(self::UTC));
        }
        if (!is_string($value) || $value === '') {
            throw new \RuntimeException('An event has an invalid archive timestamp.');
        }

        return new \DateTimeImmutable($value, new \DateTimeZone(self::UTC));
    }
}
