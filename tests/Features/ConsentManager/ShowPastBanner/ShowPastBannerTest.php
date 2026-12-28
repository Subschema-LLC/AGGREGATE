<?php

declare(strict_types=1);

namespace App\Tests\Features\ConsentManager\ShowPastBanner;

use App\Entities\ConsentBanner\BannerContent;
use App\Entities\ConsentBanner\BannerVersion;
use App\Entities\ConsentBanner\HostedBanner;
use App\Features\ConsentManager\ShowPastBanner\BannerPeriod;
use App\Features\ConsentManager\ShowPastBanner\ShowPastBanner;
use App\Tests\Support\MemoryBannerHistory;
use PHPUnit\Framework\TestCase;

final class ShowPastBannerTest extends TestCase
{
    private const SITE = 'aaaaaaaaaaaaaaaaaaaaaaaa';

    public function testPeriodsFollowEachOtherAndADayFindsWhatWasServedThen(): void
    {
        $past = new ShowPastBanner($this->history());

        self::assertSame([
            [4, '2026-12-05 12:00', null],
            [3, '2026-12-03 09:00', '2026-12-05 12:00'],
            [1, '2026-12-01 10:00', '2026-12-03 09:00'],
        ], array_map(self::times(...), $past->periods(self::SITE)), 'the repeated version 2 is left out');

        $on = static fn (string $day): array => array_column($past->periods(self::SITE, new \DateTimeImmutable($day.' UTC')), 'id');
        self::assertSame([], $on('2026-11-30'), 'before the history starts');
        self::assertSame([1], $on('2026-12-01'));
        self::assertSame([1], $on('2026-12-02'));
        self::assertSame([3, 1], $on('2026-12-03'), 'both, on the day it changed');
        self::assertSame([3], $on('2026-12-04'));
        self::assertSame([4], $on('2027-06-01'), 'the latest goes on');
    }

    public function testEachBannerHasItsOwnPeriods(): void
    {
        $history = $this->history();
        $content = new BannerContent([], 'standalone('.BannerContent::SETTINGS_MARK.')');
        $history->add(new BannerVersion(self::SITE, HostedBanner::Standalone, 'shop.example', '', $content), new \DateTimeImmutable('2026-12-04 08:00:00 UTC'));
        $periods = (new ShowPastBanner($history))->periods(self::SITE);

        self::assertSame(['standalone', 'builtin', 'builtin', 'builtin'], array_column($periods, 'banner'));
        self::assertSame([null, null], [$periods[0]->until, $periods[1]->until]);
    }

    public function testOnlyTheWebsitesOwnVersionsAreFound(): void
    {
        $past = new ShowPastBanner($this->history());

        self::assertSame(3, $past->period(self::SITE, 3)?->id);
        self::assertNull($past->period(str_repeat('b', 24), 3));
        self::assertNull($past->period(self::SITE, 99));
    }

    public function testThePageRunsTheBannerAndSendsNothing(): void
    {
        $history = new MemoryBannerHistory();
        $history->add(new BannerVersion(self::SITE, HostedBanner::BuiltIn, '<b>shop</b>', '2026.12.24', new BannerContent(
            ['text' => ['title' => '</script><script>alert(1)</script>']],
            '/* </script> <!-- */ show('.BannerContent::SETTINGS_MARK.');',
        )), new \DateTimeImmutable('2026-12-01 10:00:00 UTC'));
        $past = new ShowPastBanner($history);
        $period = $past->period(self::SITE, 1);
        self::assertInstanceOf(BannerPeriod::class, $period);
        $page = $past->page($period);

        self::assertStringContainsString('2026-12-01 10:00:00 UTC', $page);
        self::assertStringContainsString($period->fingerprint, $page);
        self::assertStringContainsString('&lt;b&gt;shop&lt;/b&gt;', $page);
        self::assertStringNotContainsString('<b>', $page);
        self::assertStringContainsString('show({"text":{"title":"\u003C/script\u003E', $page);
        self::assertSame(2, substr_count($page, '</script>'), 'nothing in the banner ends its script early');
        self::assertStringNotContainsString('<!--', $page);
        self::assertStringContainsString('default-src &#039;none&#039;', $page);
        self::assertStringNotContainsString('connect-src', $page);
    }

    public function testATurnedOffBannerSaysSo(): void
    {
        $past = new ShowPastBanner($this->history());
        $period = $past->period(self::SITE, 3);
        self::assertInstanceOf(BannerPeriod::class, $period);

        self::assertTrue($period->isOff);
        self::assertStringContainsString('turned off', $past->page($period));
        self::assertStringNotContainsString('<script>', $past->page($period));
    }

    private function history(): MemoryBannerHistory
    {
        $history = new MemoryBannerHistory();
        $history->add(MemoryBannerHistory::banner('First'), new \DateTimeImmutable('2026-12-01 10:00:00 UTC'));
        $history->add(MemoryBannerHistory::banner('First'), new \DateTimeImmutable('2026-12-01 10:00:00 UTC'));
        $history->add(MemoryBannerHistory::off(), new \DateTimeImmutable('2026-12-03 09:00:00 UTC'));
        $history->add(MemoryBannerHistory::banner('Second'), new \DateTimeImmutable('2026-12-05 12:00:00 UTC'));

        return $history;
    }

    /** @return array{int, string, ?string} */
    private static function times(BannerPeriod $period): array
    {
        return [$period->id, $period->from->format('Y-m-d H:i'), $period->until?->format('Y-m-d H:i')];
    }
}
