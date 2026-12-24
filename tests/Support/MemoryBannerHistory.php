<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entities\ConsentBanner\BannerContent;
use App\Entities\ConsentBanner\BannerHistory;
use App\Entities\ConsentBanner\BannerRecord;
use App\Entities\ConsentBanner\BannerVersion;
use App\Entities\ConsentBanner\HostedBanner;

/** A banner history kept in an array. */
final class MemoryBannerHistory implements BannerHistory
{
    /** @var list<array{BannerVersion, \DateTimeImmutable}> */
    public array $added = [];
    public ?\Throwable $failure = null;
    private static ?self $shared = null;

    /** The same history for a test and the kernel it boots; empty after $reset. */
    public static function shared(bool $reset = false): self
    {
        return self::$shared = $reset || self::$shared === null ? new self() : self::$shared;
    }

    /** A small banner whose settings hold only this title. */
    public static function banner(string $title, string $siteId = 'aaaaaaaaaaaaaaaaaaaaaaaa'): BannerVersion
    {
        return new BannerVersion($siteId, HostedBanner::BuiltIn, 'shop.example', '2026.12.24', new BannerContent(
            ['text' => ['title' => $title]],
            'show('.BannerContent::SETTINGS_MARK.');',
        ));
    }

    public static function off(): BannerVersion
    {
        return new BannerVersion('aaaaaaaaaaaaaaaaaaaaaaaa', HostedBanner::BuiltIn, 'shop.example', '2026.12.24', null);
    }

    public function latestFingerprint(string $siteId, HostedBanner $banner): ?string
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }
        $latest = null;
        foreach ($this->added as [$version]) {
            if ($version->siteId === $siteId && $version->banner === $banner) {
                $latest = $version->fingerprint();
            }
        }

        return $latest;
    }

    public function add(BannerVersion $version, \DateTimeImmutable $firstServed): void
    {
        $this->added[] = [$version, $firstServed];
    }

    public function records(string $siteId): array
    {
        $records = [];
        foreach ($this->added as $index => [$version, $time]) {
            if ($version->siteId === $siteId) {
                $records[] = new BannerRecord($index + 1, $siteId, $version->banner, $version->website, $version->release, $version->fingerprint(), $version->content === null, $time);
            }
        }

        return $records;
    }

    public function content(int $id): ?BannerContent
    {
        return ($this->added[$id - 1][0] ?? null)?->content;
    }
}
