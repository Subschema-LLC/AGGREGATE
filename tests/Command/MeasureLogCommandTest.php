<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Delivery\Cli\TrafficClassification\MeasureLogCommand;
use App\Entities\TrafficClass\BotUserAgents;
use App\Features\TrafficClassification\MeasureLog\MeasureLog;
use App\Integrations\TrafficRanges\FileRangeStore;
use App\Tests\Support\TestLogRequestRules;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class MeasureLogCommandTest extends TestCase
{
    private string $directory;
    private string $logFile;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/aggregate-measure-log-'.bin2hex(random_bytes(4));
        mkdir($this->directory, 0777, true);
        $this->logFile = $this->directory.'/access.log';
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->directory);
    }

    public function testMeasuresMixedFormatsWithoutWritingAnything(): void
    {
        $lines = [
            '198.51.100.1 - - [23/Dec/2026:12:00:00 +0000] '
                .'"GET /guide?foo=bar HTTP/1.1" 200 100 "-" "GPTBot/1.1"',
            json_encode([
                'ClientIP' => '2001:db8::2',
                'ClientRequestMethod' => 'GET',
                'ClientRequestURI' => '/llms.txt',
                'ClientRequestUserAgent' => 'Claude-User/1.0',
                'EdgeResponseStatus' => 200,
            ], JSON_THROW_ON_ERROR),
            'broken line',
        ];
        file_put_contents($this->logFile, implode("\n", $lines)."\n");
        $before = scandir($this->directory);

        $tester = $this->commandTester();
        $exit = $tester->execute(['file' => $this->logFile, '--json' => true]);

        self::assertSame(Command::SUCCESS, $exit);
        self::assertSame($before, scandir($this->directory));

        $result = json_decode($tester->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame(3, $result['total_lines']);
        self::assertSame(1, $result['malformed_lines']);
        self::assertSame(2, $result['measured_requests']);
        self::assertSame(2, $result['automated_requests']);
        self::assertSame(100.0, (float) $result['automated_share']);
        self::assertSame(1, $result['by_class']['crawler']);
        self::assertSame(1, $result['by_class']['ai_fetcher']);
        self::assertSame(1, $result['by_operator']['openai']);
        self::assertSame(1, $result['by_operator']['anthropic']);
    }

    public function testRendersReadableSummaryTable(): void
    {
        file_put_contents(
            $this->logFile,
            '198.51.100.1 - - [23/Dec/2026:12:00:00 +0000] "GET / HTTP/1.1" 200 100 "-" "curl/8.7.1"'."\n",
        );

        $tester = $this->commandTester();
        $exit = $tester->execute(['file' => $this->logFile]);

        self::assertSame(Command::SUCCESS, $exit);
        $output = $tester->getDisplay();
        self::assertStringContainsString('By class', $output);
        self::assertStringContainsString('By confidence', $output);
        self::assertStringContainsString('Top pages (automated)', $output);
        self::assertStringContainsString('Nothing was stored', $output);
    }

    public function testRefusesMissingFile(): void
    {
        $tester = $this->commandTester();

        self::assertSame(Command::INVALID, $tester->execute(['file' => $this->directory.'/missing.log']));
    }

    private function commandTester(): CommandTester
    {
        $bots = new class implements BotUserAgents {
            public function isBot(string $userAgent): bool
            {
                return false;
            }
        };

        return new CommandTester(new Command(null, new MeasureLogCommand(
            new MeasureLog(new FileRangeStore($this->directory.'/ranges'), $bots, new TestLogRequestRules()),
        )));
    }
}
