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
        \DateTimeInterface::RFC3339_EXTENDED,
        \DateTimeInterface::RFC3339,
        \DateTimeInterface::ATOM,
        '!Y-m-d\TH:i:s\Z',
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
            if ($seconds > 1e15) {
                $seconds /= 1e9;
            } elseif ($seconds > 1e12) {
                $seconds /= 1e3;
            }

            return (new \DateTimeImmutable('@'.(int) $seconds))
                ->setTimezone(new \DateTimeZone(self::UTC));
        }

        $utc = new \DateTimeZone(self::UTC);
        $normalized = preg_replace('/(\.\d{6})\d+/', '$1', $trimmed) ?? $trimmed;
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
