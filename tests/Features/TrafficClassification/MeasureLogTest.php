<?php

declare(strict_types=1);

namespace App\Tests\Features\TrafficClassification;

use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\KnownAgents;
use App\Entities\TrafficClass\PublishedRanges;
use App\Entities\TrafficClass\RangeSource;
use App\Entities\TrafficClass\TrafficClass;
use App\Features\TrafficClassification\MeasureLog\MeasureLog;
use App\Tests\Support\TestLogRequestRules;
use PHPUnit\Framework\TestCase;

final class MeasureLogTest extends TestCase
{
    public function testCountsEveryKnownBotTokenAndDiscardsPrivateFields(): void
    {
        $lines = [];
        foreach (KnownAgents::tokens() as $token) {
            $lines[] = sprintf(
                '198.51.100.1 - - [23/Dec/2026:12:00:00 +0000] '
                .'"GET /docs?secret=123 HTTP/1.1" 200 100 "-" "%s/1.0"',
                $token,
            );
        }
        $lines[] = '203.0.113.5 - - [23/Dec/2026:12:00:00 +0000] '
            .'"GET /about HTTP/1.1" 200 100 "-" "Mozilla/5.0 Chrome/131.0 Safari/537.36"';
        $lines[] = '203.0.113.6 - - [23/Dec/2026:12:00:00 +0000] '
            .'"GET /llms.txt HTTP/1.1" 200 50 "-" "curl/8.7.1"';
        $lines[] = '203.0.113.7 - - [23/Dec/2026:12:00:00 +0000] '
            .'"GET /llms.txt HTTP/1.1" 200 50 "-" "-"';
        $lines[] = '203.0.113.9 - - [23/Dec/2026:12:00:00 +0000] '
            .'"GET /llms.txt HTTP/1.1" 200 50';
        $lines[] = '203.0.113.8 - - [23/Dec/2026:12:00:00 +0000] '
            .'"GET /logo.png HTTP/1.1" 200 999 "-" "GPTBot/1.0"';
        $lines[] = 'malformed line';

        $feature = new MeasureLog($this->emptyRanges(), $this->noBots(), new TestLogRequestRules());
        $summary = $feature->measure($lines, 10);

        $expectedBots = count(KnownAgents::tokens());
        self::assertSame($expectedBots + 6, $summary['total_lines']);
        self::assertSame(1, $summary['malformed_lines']);
        self::assertSame(1, $summary['skipped_lines']);
        self::assertSame(1, $summary['skipped_no_user_agent']);
        self::assertSame($expectedBots + 3, $summary['measured_requests']);
        self::assertSame(1, $summary['human_requests']);
        self::assertSame($expectedBots + 2, $summary['automated_requests']);
        // OAI-AdsBot from KnownAgents plus curl and the empty User-Agent.
        self::assertSame(3, $summary['by_class']['automation']);
        self::assertSame(1, $summary['by_confidence']['inferred'] - $summary['human_requests']);
        self::assertSame('/docs', $summary['top_pages'][0]['path']);
        self::assertSame($expectedBots, $summary['top_pages'][0]['count']);
        self::assertSame('/llms.txt', $summary['top_pages'][1]['path']);
        self::assertSame(2, $summary['top_pages'][1]['count']);

        $json = json_encode($summary, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('198.51.100.1', $json);
        self::assertStringNotContainsString('secret=123', $json);
        self::assertStringNotContainsString('GPTBot/1.0', $json);
    }

    public function testUsesVerifiedPublishedRangesWhenPresent(): void
    {
        $ranges = new class implements PublishedRanges {
            public function sourcesContaining(string $ip): array
            {
                if ($ip === '192.0.2.42') {
                    return [new RangeSource('openai-gptbot', 'openai', class: TrafficClass::Crawler)];
                }

                return [];
            }
        };
        $feature = new MeasureLog($ranges, $this->noBots(), new TestLogRequestRules());
        $summary = $feature->measure([
            '192.0.2.42 - - [23/Dec/2026:12:00:00 +0000] "GET / HTTP/1.1" 200 100 "-" "Mozilla/5.0"',
        ]);

        self::assertSame(1, $summary['by_class']['crawler']);
        self::assertSame(1, $summary['by_confidence']['verified']);
        self::assertSame(1, $summary['by_operator']['openai']);
    }

    private function emptyRanges(): PublishedRanges
    {
        return new class implements PublishedRanges {
            public function sourcesContaining(string $ip): array
            {
                return [];
            }
        };
    }

    private function noBots(): BotUserAgents
    {
        return new class implements BotUserAgents {
            public function isBot(string $userAgent): bool
            {
                return false;
            }
        };
    }
}
