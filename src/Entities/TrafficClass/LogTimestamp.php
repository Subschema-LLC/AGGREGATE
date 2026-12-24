<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Parses an access-log timestamp into a UTC DateTimeImmutable, returning null
 * when the timestamp is absent or unparseable.
 */
final class LogTimestamp
{
    private const UTC = 'UTC';

    private const FORMATS = [
        '!d/M/Y:H:i:s O',
        '!Y-m-d\TH:i:sP',
        '!Y-m-d H:i:s',
    ];

    public static function parse(?string $value): ?\DateTimeImmutable
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }
        if (is_numeric($trimmed)) {
            $seconds = (float) $trimmed;
            if (!is_finite($seconds) || $seconds <= 0.0) {
                return null;
            }
            // Seconds, milliseconds, microseconds or nanoseconds, by magnitude.
            foreach ([1e17 => 1e9, 1e14 => 1e6, 1e11 => 1e3] as $above => $perSecond) {
                if ($seconds > (float) $above) {
                    $seconds /= $perSecond;
                    break;
                }
            }

            return (new \DateTimeImmutable('@'.(int) $seconds))
                ->setTimezone(new \DateTimeZone(self::UTC));
        }

        $utc = new \DateTimeZone(self::UTC);
        // Only the hour is kept, so a fraction of a second of any length is dropped.
        $normalized = preg_replace('/(:\d{2})\.\d{1,9}(?=\D|$)/', '$1', $trimmed) ?? $trimmed;
        foreach (self::FORMATS as $format) {
            $parsed = \DateTimeImmutable::createFromFormat($format, $normalized, $utc);
            $errors = \DateTimeImmutable::getLastErrors();
            $clean = $errors === false
                || ($errors['warning_count'] === 0 && $errors['error_count'] === 0);
            if ($parsed instanceof \DateTimeImmutable && $clean) {
                return $parsed->setTimezone($utc);
            }
        }

        return null;
    }

    public static function startOfHour(\DateTimeImmutable $timestamp): \DateTimeImmutable
    {
        $utc = $timestamp->setTimezone(new \DateTimeZone(self::UTC));

        return $utc->setTime((int) $utc->format('G'), 0, 0);
    }
}
