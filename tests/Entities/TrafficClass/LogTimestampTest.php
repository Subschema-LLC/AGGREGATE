<?php

declare(strict_types=1);

namespace App\Tests\Entities\TrafficClass;

use App\Entities\TrafficClass\LogLineParser;
use App\Entities\TrafficClass\LogTimestamp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LogTimestampTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function sameMoment(): iterable
    {
        yield 'combined log' => ['24/Dec/2026:10:15:30 -0600'];
        yield 'no fraction' => ['2026-12-24T16:15:30Z'];
        foreach (range(1, 9) as $digits) {
            yield $digits.' decimals' => ['2026-12-24T16:15:30.'.str_repeat('4', $digits).'Z'];
        }
        yield 'fraction and offset' => ['2026-12-24T10:15:30.1234567-06:00'];
        yield 'space' => ['2026-12-24 16:15:30.12'];
        yield 'unix seconds' => ['1798128930'];
        yield 'unix seconds with a fraction' => ['1798128930.123'];
        yield 'unix milliseconds' => ['1798128930123'];
        yield 'unix microseconds' => ['1798128930123456'];
        yield 'unix nanoseconds' => ['1798128930123456789'];
    }

    #[DataProvider('sameMoment')]
    public function testReadsEveryDocumentedFormat(string $logged): void
    {
        self::assertSame(
            '2026-12-24T16:15:30+00:00',
            LogTimestamp::parse($logged)?->format(\DateTimeInterface::ATOM),
        );
    }

    public function testRejectsWhatIsNotATime(): void
    {
        foreach ([null, '', '-', '0', '-5', 'yesterday', '2026-13-40T00:00:00Z'] as $logged) {
            self::assertNull(LogTimestamp::parse($logged), (string) $logged);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function numericLines(): iterable
    {
        yield 'Cloudflare unix nanoseconds' => [
            '{"ClientRequestMethod":"GET","ClientRequestURI":"/a","EdgeResponseStatus":200,'
            .'"EdgeStartTimestamp":1798128930123456789}',
        ];
        yield 'Cloudflare unix seconds' => [
            '{"ClientRequestMethod":"GET","ClientRequestURI":"/a","EdgeResponseStatus":200,'
            .'"EdgeStartTimestamp":1798128930}',
        ];
        yield 'flat JSON' => ['{"method":"GET","uri":"/a","status":200,"ts":1798128930.25}'];
        yield 'Caddy' => ['{"request":{"method":"GET","uri":"/a"},"status":200,"ts":1798128930.25}'];
    }

    #[DataProvider('numericLines')]
    public function testReadsNumericTimestampsInJsonLogs(string $line): void
    {
        self::assertSame(
            '2026-12-24T16:15:30+00:00',
            LogTimestamp::parse(LogLineParser::parse($line)?->timestamp)
                ?->format(\DateTimeInterface::ATOM),
        );
    }
}
