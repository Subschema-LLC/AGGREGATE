<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/** Reads the typed fields LogLineParser needs from one decoded access log line. */
final class LogFields
{
    /**
     * The first of these fields the line has, or null when it has none.
     *
     * @param array<mixed> $data
     */
    public static function userAgentField(array $data, string ...$fields): ?string
    {
        foreach ($fields as $field) {
            if (array_key_exists($field, $data)) {
                return self::userAgent(self::stringValue($data[$field]));
            }
        }

        return null;
    }

    /** Log formats write "-" for a header the request did not send. */
    public static function userAgent(string $logged): string
    {
        return $logged === '-' ? '' : $logged;
    }

    /** @param array<mixed> $headers */
    public static function headerValue(array $headers, string $name): string
    {
        foreach ($headers as $key => $value) {
            if (is_string($key) && strcasecmp($key, $name) === 0) {
                if (is_array($value)) {
                    return self::stringValue($value[0] ?? null);
                }

                return self::stringValue($value);
            }
        }

        return '';
    }

    public static function validIp(string $candidate): string
    {
        return filter_var($candidate, FILTER_VALIDATE_IP) !== false ? $candidate : '';
    }

    public static function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    public static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    /** A timestamp written as text or as a number, such as Unix seconds or nanoseconds. */
    public static function timestamp(mixed $value): ?string
    {
        return is_int($value) || is_float($value)
            ? (string) $value
            : self::nullableString($value);
    }

    /** The host a request named, or null when the log has none ("-"). */
    public static function host(mixed $value): ?string
    {
        return $value === '-' ? null : self::nullableString($value);
    }

    public static function intValue(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_string($value) && ctype_digit($value)) {
            return (int) $value;
        }

        return null;
    }
}
