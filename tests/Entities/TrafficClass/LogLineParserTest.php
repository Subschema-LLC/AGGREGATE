<?php

declare(strict_types=1);

namespace App\Tests\Entities\TrafficClass;

use App\Entities\TrafficClass\LogLineParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LogLineParserTest extends TestCase
{
    public function testParsesNginxCombinedFormat(): void
    {
        $line = '198.51.100.10 - - [23/Dec/2026:12:00:00 +0000] '
            .'"GET /docs/start?ref=abc HTTP/1.1" 200 1234 "https://example.org" "GPTBot/1.1"';
        $parsed = LogLineParser::parse($line);

        self::assertNotNull($parsed);
        self::assertSame('GET', $parsed->method);
        self::assertSame('/docs/start?ref=abc', $parsed->target);
        self::assertSame(200, $parsed->status);
        self::assertSame('GPTBot/1.1', $parsed->userAgent);
        self::assertSame('198.51.100.10', $parsed->ip);
        self::assertSame('23/Dec/2026:12:00:00 +0000', $parsed->timestamp);
    }

    public function testParsesCommonLogFormatWithNoUserAgent(): void
    {
        $line = '203.0.113.5 - frank [23/Dec/2026:12:00:00 +0000] "GET / HTTP/1.1" 200 512';
        $parsed = LogLineParser::parse($line);

        self::assertNotNull($parsed);
        self::assertSame('GET', $parsed->method);
        self::assertSame('/', $parsed->target);
        self::assertSame(200, $parsed->status);
        self::assertSame('', $parsed->userAgent);
        self::assertSame('203.0.113.5', $parsed->ip);
    }

    public function testParsesCaddyJsonFormat(): void
    {
        $line = json_encode([
            'ts' => 1766491200.123,
            'status' => 200,
            'request' => [
                'remote_ip' => '198.51.100.20',
                'method' => 'GET',
                'uri' => '/llms.txt',
                'host' => 'example.com',
                'headers' => ['User-Agent' => ['Claude-User/1.0']],
            ],
        ], JSON_THROW_ON_ERROR);
        $parsed = LogLineParser::parse($line);

        self::assertNotNull($parsed);
        self::assertSame('GET', $parsed->method);
        self::assertSame('/llms.txt', $parsed->target);
        self::assertSame(200, $parsed->status);
        self::assertSame('Claude-User/1.0', $parsed->userAgent);
        self::assertSame('198.51.100.20', $parsed->ip);
        self::assertSame('example.com', $parsed->host);
    }

    public function testParsesCloudflareLogpushJsonFormat(): void
    {
        $line = json_encode([
            'ClientIP' => '2001:db8::1',
            'ClientRequestMethod' => 'GET',
            'ClientRequestURI' => '/pricing?utm_source=x',
            'ClientRequestHost' => 'example.com',
            'ClientRequestUserAgent' => 'PerplexityBot/1.0',
            'EdgeResponseStatus' => 200,
            'EdgeStartTimestamp' => '2026-12-23T12:00:00Z',
        ], JSON_THROW_ON_ERROR);
        $parsed = LogLineParser::parse($line);

        self::assertNotNull($parsed);
        self::assertSame('GET', $parsed->method);
        self::assertSame('/pricing?utm_source=x', $parsed->target);
        self::assertSame(200, $parsed->status);
        self::assertSame('PerplexityBot/1.0', $parsed->userAgent);
        self::assertSame('2001:db8::1', $parsed->ip);
        self::assertSame('example.com', $parsed->host);
    }

    public function testParsesFlatJsonFormat(): void
    {
        $line = json_encode([
            'remote_addr' => '192.0.2.8',
            'request' => 'GET /data.json HTTP/2.0',
            'status' => '200',
            'http_user_agent' => 'curl/8.7.1',
            'host' => 'example.com',
        ], JSON_THROW_ON_ERROR);
        $parsed = LogLineParser::parse($line);

        self::assertNotNull($parsed);
        self::assertSame('GET', $parsed->method);
        self::assertSame('/data.json', $parsed->target);
        self::assertSame(200, $parsed->status);
        self::assertSame('curl/8.7.1', $parsed->userAgent);
        self::assertSame('192.0.2.8', $parsed->ip);
    }

    #[DataProvider('malformedLineProvider')]
    public function testReturnsNullForMalformedOrBlankLines(string $line): void
    {
        self::assertNull(LogLineParser::parse($line));
    }

    /** @return iterable<string, array{string}> */
    public static function malformedLineProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'garbage' => ['not a log line'];
        yield 'broken-json' => ['{"status": 200'];
        yield 'json-missing-fields' => ['{"hello": "world"}'];
        yield 'json-non-object' => ['[1,2,3]'];
    }
}
