<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\ShowPastBanner;

use App\Entities\ConsentBanner\BannerHistory;

/**
 * Which consent banner a website's visitors were shown, and when. Read only.
 * A version lasts until the next one was first served, so the periods of one
 * banner follow each other without gaps from the day its history starts.
 */
final class ShowPastBanner
{
    public function __construct(private readonly BannerHistory $history)
    {
    }

    /**
     * The website's versions, newest first; with a day, only those served
     * during that UTC day. Two servers that notice the same change at once can
     * both add it, so repeats of the version before are left out.
     *
     * @return list<BannerPeriod>
     */
    public function periods(string $siteId, ?\DateTimeImmutable $day = null): array
    {
        $periods = [];
        $next = [];
        $kept = [];
        $last = [];
        foreach ($this->history->records($siteId) as $record) {
            $banner = $record->banner->value;
            if (($last[$banner] ?? null) !== $record->fingerprint) {
                $kept[] = $record;
                $last[$banner] = $record->fingerprint;
            }
        }
        foreach (array_reverse($kept) as $record) {
            $banner = $record->banner->value;
            $periods[] = BannerPeriod::of($record, $next[$banner] ?? null);
            $next[$banner] = $record->firstServed;
        }
        if ($day === null) {
            return $periods;
        }
        $start = $day->setTimezone(new \DateTimeZone('UTC'))->setTime(0, 0);
        $end = $start->modify('+1 day');

        return array_values(array_filter(
            $periods,
            static fn (BannerPeriod $period): bool => $period->overlaps($start, $end),
        ));
    }

    /** One of the website's versions, or null when it has none with this ID. */
    public function period(string $siteId, int $id): ?BannerPeriod
    {
        foreach ($this->periods($siteId) as $period) {
            if ($period->id === $id) {
                return $period;
            }
        }

        return null;
    }

    /** A page of its own that shows the version as visitors saw it. */
    public function page(BannerPeriod $period): string
    {
        return BannerPage::html($period, $this->history->content($period->id));
    }
}
