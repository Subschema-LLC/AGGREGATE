<?php

declare(strict_types=1);

namespace App\Tests\Delivery\Cli\ConsentManager;

use App\Delivery\Cli\ConsentManager\HistoryCommand;
use App\Features\ConsentManager\ShowPastBanner\ShowPastBanner;
use App\Tests\Support\MemoryBannerHistory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class HistoryCommandTest extends TestCase
{
    private const SITE = 'aaaaaaaaaaaaaaaaaaaaaaaa';

    private string $file;

    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir().'/aggregate-banner-'.bin2hex(random_bytes(8)).'.html';
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testListsTheBannersOfADay(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute(['site' => self::SITE, '--json' => true]));
        $all = json_decode($tester->getDisplay(), true, 8, JSON_THROW_ON_ERROR);
        self::assertSame([2, 1], array_column($all, 'id'));
        self::assertSame(['2026-12-01T10:00:00+00:00', '2026-12-03T09:00:00+00:00'], [$all[1]['first_served'], $all[1]['served_until']]);

        $tester->execute(['site' => self::SITE, '--on' => '2026-12-02', '--json' => true]);
        self::assertSame([1], array_column(json_decode($tester->getDisplay(), true, 8, JSON_THROW_ON_ERROR), 'id'));

        self::assertSame(Command::SUCCESS, $tester->execute(['site' => self::SITE]));
        self::assertStringContainsString('2026-12-03 09:00:00', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['site' => self::SITE, '--on' => '2026-11-01']));
        self::assertStringContainsString('No banner is kept for that day', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute(['site' => self::SITE, '--on' => '2026-02-30']));
    }

    public function testWritesOneBannerToANewFileOnly(): void
    {
        $tester = $this->tester();
        $write = ['site' => self::SITE, '--id' => '1', '--output' => $this->file];

        self::assertSame(Command::SUCCESS, $tester->execute($write), $tester->getDisplay());
        self::assertStringContainsString('"title":"First"', (string) file_get_contents($this->file));

        file_put_contents($this->file, 'mine');
        self::assertSame(Command::FAILURE, $tester->execute($write));
        self::assertSame('mine', file_get_contents($this->file));

        self::assertSame(Command::FAILURE, $tester->execute(['--id' => 'nine'] + $write));
        self::assertSame(Command::INVALID, $tester->execute(['site' => self::SITE, '--id' => '1']));
    }

    private function tester(): CommandTester
    {
        $history = new MemoryBannerHistory();
        $history->add(MemoryBannerHistory::banner('First'), new \DateTimeImmutable('2026-12-01 10:00:00 UTC'));
        $history->add(MemoryBannerHistory::banner('Second'), new \DateTimeImmutable('2026-12-03 09:00:00 UTC'));

        return new CommandTester(new Command(null, new HistoryCommand(new ShowPastBanner($history))));
    }
}
