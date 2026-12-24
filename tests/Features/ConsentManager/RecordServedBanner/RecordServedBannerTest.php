<?php

declare(strict_types=1);

namespace App\Tests\Features\ConsentManager\RecordServedBanner;

use App\Entities\ConsentBanner\BannerVersion;
use App\Entities\ConsentBanner\HostedBanner;
use App\Entities\ConsentBanner\ServedBanners;
use App\Features\ConsentManager\RecordServedBanner\RecordServedBanner;
use App\Tests\Support\MemoryBannerHistory;
use PHPUnit\Framework\TestCase;

final class RecordServedBannerTest extends TestCase
{
    public function testOnlyAChangeAddsAVersion(): void
    {
        $history = new MemoryBannerHistory();
        $served = new class implements ServedBanners {
            public BannerVersion $now;

            public function current(string $siteId, HostedBanner $banner): BannerVersion
            {
                return $this->now;
            }
        };
        $record = new RecordServedBanner($served, $history);
        $site = str_repeat('a', 24);
        $time = new \DateTimeImmutable('2026-12-24 10:00:00 UTC');

        $added = [];
        foreach ([
            MemoryBannerHistory::banner('First'),
            MemoryBannerHistory::banner('First'),
            MemoryBannerHistory::banner('Second'),
            MemoryBannerHistory::off(),
            MemoryBannerHistory::off(),
            MemoryBannerHistory::banner('First'),
        ] as $version) {
            $served->now = $version;
            $added[] = $record->record($site, 'builtin', $time);
        }

        self::assertSame([true, false, true, true, false, true], $added);
        self::assertCount(4, $history->added);
    }
}
