<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Parses one access log line into a ParsedLogLine, or null when blank or
 * malformed. Supports Nginx/Apache Combined and Common formats, Caddy JSON,
 * Cloudflare Logpush JSON, and flat JSON logs.
 */
final class LogLineParser
{
    private const COMBINED_PATTERN = '/^(\S+)\s+\S+\s+\S+\s+\[([^\]]+)\]\s+'
        .'"([A-Z]+)\s+(\S+)\s+HTTP\/[0-9.]+"\s+(\d{3})\s+\S+'
        .'(?:\s+"(?:[^"\\\\]|\\\\.)*"\s+"((?:[^"\\\\]|\\\\.)*)")?/';

    public static function parse(string $line): ?ParsedLogLine
    {
        $trimmed = trim($line);
        if ($trimmed === '') {
            return null;
        }
        if ($trimmed[0] === '{') {
            return self::parseJson($trimmed);
        }

        return self::parseText($trimmed);
    }

    private static function parseText(string $line): ?ParsedLogLine
    {
        if (preg_match(self::COMBINED_PATTERN, $line, $m) !== 1) {
            return null;
        }
        $userAgent = isset($m[6]) ? stripcslashes($m[6]) : '';
        if ($userAgent === '-') {
            $userAgent = '';
        }

        return new ParsedLogLine(
            method: $m[3],
            target: $m[4],
            status: (int) $m[5],
            userAgent: $userAgent,
            ip: self::validIp($m[1]),
            timestamp: $m[2],
        );
    }

    private static function parseJson(string $line): ?ParsedLogLine
    {
        try {
            $data = json_decode($line, true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
        if (!is_array($data)) {
            return null;
        }
        if (isset($data['ClientRequestMethod']) && isset($data['ClientRequestURI'])) {
            return self::parseCloudflare($data);
        }
        if (isset($data['request']) && is_array($data['request'])) {
            return self::parseCaddy($data);
        }

        return self::parseFlatJson($data);
    }

    /** @param array<mixed> $data */
    private static function parseCloudflare(array $data): ?ParsedLogLine
    {
        $method = self::stringValue($data['ClientRequestMethod'] ?? null);
        $target = self::stringValue($data['ClientRequestURI'] ?? null);
        $status = self::intValue($data['EdgeResponseStatus'] ?? null);
        if ($method === '' || $target === '' || $status === null) {
            return null;
        }

        return new ParsedLogLine(
            method: $method,
            target: $target,
            status: $status,
            userAgent: self::stringValue($data['ClientRequestUserAgent'] ?? null),
            ip: self::validIp(self::stringValue($data['ClientIP'] ?? null)),
            host: self::nullableString($data['ClientRequestHost'] ?? null),
            timestamp: self::nullableString($data['EdgeStartTimestamp'] ?? null),
        );
    }

    /** @param array<mixed> $data */
    private static function parseCaddy(array $data): ?ParsedLogLine
    {
        $request = $data['request'];
        $method = self::stringValue($request['method'] ?? null);
        $target = self::stringValue($request['uri'] ?? null);
        $status = self::intValue($data['status'] ?? null);
        if ($method === '' || $target === '' || $status === null) {
            return null;
        }
        $headers = is_array($request['headers'] ?? null) ? $request['headers'] : [];
        $userAgent = self::headerValue($headers, 'User-Agent');
        $ip = self::stringValue($request['client_ip'] ?? $request['remote_ip'] ?? null);
        $timestamp = isset($data['ts']) && is_scalar($data['ts']) ? (string) $data['ts'] : null;

        return new ParsedLogLine(
            method: $method,
            target: $target,
            status: $status,
            userAgent: $userAgent,
            ip: self::validIp($ip),
            host: self::nullableString($request['host'] ?? null),
            timestamp: $timestamp,
        );
    }

    /** @param array<mixed> $data */
    private static function parseFlatJson(array $data): ?ParsedLogLine
    {
        $method = self::stringValue($data['method'] ?? $data['request_method'] ?? null);
        $target = self::stringValue(
            $data['uri'] ?? $data['path'] ?? $data['request_uri'] ?? null,
        );
        if (($method === '' || $target === '') && is_string($data['request'] ?? null)) {
            if (preg_match('/^([A-Z]+)\s+(\S+)/', $data['request'], $m) === 1) {
                $method = $method === '' ? $m[1] : $method;
                $target = $target === '' ? $m[2] : $target;
            }
        }
        $status = self::intValue($data['status'] ?? $data['response_status'] ?? null);
        if ($method === '' || $target === '' || $status === null) {
            return null;
        }
        $userAgent = self::stringValue(
            $data['user_agent'] ?? $data['http_user_agent'] ?? null,
        );
        $ip = self::stringValue(
            $data['remote_addr'] ?? $data['client_ip'] ?? $data['ip'] ?? null,
        );
        $timestamp = self::nullableString(
            $data['time_iso8601'] ?? $data['time_local'] ?? $data['time'] ?? $data['ts'] ?? null,
        );

        return new ParsedLogLine(
            method: $method,
            target: $target,
            status: $status,
            userAgent: $userAgent === '-' ? '' : $userAgent,
            ip: self::validIp($ip),
            host: self::nullableString($data['host'] ?? null),
            timestamp: $timestamp,
        );
    }

    /** @param array<mixed> $headers */
    private static function headerValue(array $headers, string $name): string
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

    private static function validIp(string $candidate): string
    {
        return filter_var($candidate, FILTER_VALIDATE_IP) !== false ? $candidate : '';
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function nullableString(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function intValue(mixed $value): ?int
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
