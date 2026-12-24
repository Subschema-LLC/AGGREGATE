<?php

declare(strict_types=1);

namespace App\Tests\Entities\TrafficClass;

use App\Entities\TrafficClass\Classification;
use App\Entities\TrafficClass\Confidence;
use App\Entities\TrafficClass\LogAutomation;
use App\Entities\TrafficClass\TrafficClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LogAutomationTest extends TestCase
{
    #[DataProvider('httpClientProvider')]
    public function testRecognizesHttpClientsAndCliToolsForLogs(
        string $userAgent,
        ?string $expectedOperator,
    ): void {
        $human = new Classification(TrafficClass::Human, Confidence::Inferred);
        $result = LogAutomation::refine($human, $userAgent);

        self::assertSame(TrafficClass::Automation, $result->class);
        self::assertSame(Confidence::Declared, $result->confidence);
        self::assertSame($expectedOperator, $result->operator);
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function httpClientProvider(): iterable
    {
        yield 'curl' => ['curl/8.7.1', null];
        yield 'python-requests' => ['python-requests/2.32.3', null];
        yield 'go' => ['Go-http-client/2.0', null];
        yield 'node-fetch' => ['node-fetch/3.3.2', null];
        yield 'undici' => ['undici', null];
        yield 'claude-code' => ['Claude-Code/1.0', 'anthropic'];
        yield 'claude-code-space' => ['Claude Code/1.0', 'anthropic'];
        yield 'wget' => ['Wget/1.21.4', null];
    }

    public function testEmptyUserAgentInLogsIsInferredAutomation(): void
    {
        $human = new Classification(TrafficClass::Human, Confidence::Inferred);

        foreach (['', '   ', "\t"] as $ua) {
            $result = LogAutomation::refine($human, $ua);
            self::assertSame(TrafficClass::Automation, $result->class);
            self::assertSame(Confidence::Inferred, $result->confidence);
            self::assertNull($result->operator);
        }
    }

    public function testOrdinaryBrowserRemainsHuman(): void
    {
        $human = new Classification(TrafficClass::Human, Confidence::Inferred);
        $ua = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 '
            .'(KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

        self::assertSame($human, LogAutomation::refine($human, $ua));
    }

    public function testAlreadyAutomatedClassificationIsKept(): void
    {
        $crawler = new Classification(TrafficClass::Crawler, Confidence::Verified, 'openai');

        self::assertSame($crawler, LogAutomation::refine($crawler, 'curl/8.7.1'));
        self::assertSame($crawler, LogAutomation::refine($crawler, ''));
    }
}
