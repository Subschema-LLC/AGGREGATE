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

        return new ParsedLogLine(
            method: $m[3],
            target: $m[4],
            status: (int) $m[5],
            userAgent: isset($m[6]) ? LogFields::userAgent(stripcslashes($m[6])) : null,
            ip: LogFields::validIp($m[1]),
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
        $method = LogFields::stringValue($data['ClientRequestMethod'] ?? null);
        $target = LogFields::stringValue($data['ClientRequestURI'] ?? null);
        $status = LogFields::intValue($data['EdgeResponseStatus'] ?? null);
        if ($method === '' || $target === '' || $status === null) {
            return null;
        }

        return new ParsedLogLine(
            method: $method,
            target: $target,
            status: $status,
            userAgent: LogFields::userAgentField($data, 'ClientRequestUserAgent'),
            ip: LogFields::validIp(LogFields::stringValue($data['ClientIP'] ?? null)),
            host: LogFields::nullableString($data['ClientRequestHost'] ?? null),
            timestamp: LogFields::nullableString($data['EdgeStartTimestamp'] ?? null),
        );
    }

    /** @param array<mixed> $data */
    private static function parseCaddy(array $data): ?ParsedLogLine
    {
        $request = $data['request'];
        $method = LogFields::stringValue($request['method'] ?? null);
        $target = LogFields::stringValue($request['uri'] ?? null);
        $status = LogFields::intValue($data['status'] ?? null);
        if ($method === '' || $target === '' || $status === null) {
            return null;
        }
        $ip = LogFields::stringValue($request['client_ip'] ?? $request['remote_ip'] ?? null);
        $timestamp = isset($data['ts']) && is_scalar($data['ts']) ? (string) $data['ts'] : null;

        return new ParsedLogLine(
            method: $method,
            target: $target,
            status: $status,
            // Caddy lists the headers a request sent, so a missing one was not sent.
            userAgent: is_array($request['headers'] ?? null)
                ? LogFields::headerValue($request['headers'], 'User-Agent')
                : null,
            ip: LogFields::validIp($ip),
            host: LogFields::nullableString($request['host'] ?? null),
            timestamp: $timestamp,
        );
    }

    /** @param array<mixed> $data */
    private static function parseFlatJson(array $data): ?ParsedLogLine
    {
        $method = LogFields::stringValue($data['method'] ?? $data['request_method'] ?? null);
        $target = LogFields::stringValue(
            $data['uri'] ?? $data['path'] ?? $data['request_uri'] ?? null,
        );
        if (($method === '' || $target === '') && is_string($data['request'] ?? null)) {
            if (preg_match('/^([A-Z]+)\s+(\S+)/', $data['request'], $m) === 1) {
                $method = $method === '' ? $m[1] : $method;
                $target = $target === '' ? $m[2] : $target;
            }
        }
        $status = LogFields::intValue($data['status'] ?? $data['response_status'] ?? null);
        if ($method === '' || $target === '' || $status === null) {
            return null;
        }
        $ip = LogFields::stringValue(
            $data['remote_addr'] ?? $data['client_ip'] ?? $data['ip'] ?? null,
        );
        $timestamp = LogFields::nullableString(
            $data['time_iso8601'] ?? $data['time_local'] ?? $data['time'] ?? $data['ts'] ?? null,
        );

        return new ParsedLogLine(
            method: $method,
            target: $target,
            status: $status,
            userAgent: LogFields::userAgentField($data, 'user_agent', 'http_user_agent'),
            ip: LogFields::validIp($ip),
            host: LogFields::nullableString($data['host'] ?? null),
            timestamp: $timestamp,
        );
    }
}
