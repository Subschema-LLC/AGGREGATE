<?php

declare(strict_types=1);

namespace App\Tests\Entities\ConsentManager;

use App\Entities\ConsentManager\ConsentManager;
use App\Entities\ConsentManager\ConsentRenewal;
use App\Entities\ConsentManager\ConsentTrackerCheck;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** trackers, declaration, tracker_check, consent_lifetime_days and revision. */
final class ConsentListingsTest extends TestCase
{
    private const ROW = [
        'name' => '_ga', 'provider' => 'Google', 'category' => 'analytics',
        'purpose' => 'Counts visits', 'duration' => '2 years',
    ];

    public function testNothingReachesTheBrowserUntilASettingIsUsed(): void
    {
        $browser = ConsentManager::toBrowserConfig(ConsentManager::validate([], 'Shop'));
        $keys = [
            'trackers', 'declaration', 'trackerCheck', 'consentLifetimeDays', 'revision',
        ];

        self::assertSame([], array_intersect($keys, array_keys($browser)));
    }

    public function testATrackerRowTakesItsVendorsValuesWhereItHasNone(): void
    {
        $browser = $this->browser(['trackers' => [
            ['vendor' => 'meta-pixel'],
            ['vendor' => 'google-analytics', 'name' => 'Our GA', 'category' => 'statistics'],
            ['name' => 'Load balancer', 'category' => 'necessary'],
        ]]);

        self::assertSame('Meta Pixel', $browser['trackers'][0]['name']);
        self::assertSame('marketing', $browser['trackers'][0]['category']);
        self::assertStringStartsWith('https://', $browser['trackers'][0]['url']);
        self::assertSame('Our GA', $browser['trackers'][1]['name']);
        self::assertSame(
            ['name' => 'Load balancer', 'category' => 'necessary'],
            $browser['trackers'][2],
        );
    }

    public function testRenewalSettingsReachTheBrowser(): void
    {
        $browser = $this->browser(['consent_lifetime_days' => 180, 'revision' => '2026-12']);

        self::assertSame(180, $browser['consentLifetimeDays']);
        self::assertSame('2026-12', $browser['revision']);
        self::assertSame([], ConsentRenewal::validate([], 'p'));
    }

    public function testTheCheckReachesTheBrowserOnlyWithAValue(): void
    {
        $tags = [['name' => 'ads', 'category' => 'marketing', 'src' => 'https://a.example/x.js']];
        $check = ['site_hosts' => ['cdn.example'], 'expected' => ['fonts.example/css']];

        self::assertArrayNotHasKey('trackerCheck', $this->browser(['tracker_check' => $check]));
        $on = ConsentTrackerCheck::validate($check + ['value' => 'shop'], 'p');
        self::assertSame([
            'value' => 'shop', 'siteHosts' => ['cdn.example'], 'expected' => ['fonts.example/css'],
            'tags' => $tags,
        ], ConsentTrackerCheck::toBrowserConfig($on, $tags));
    }

    public function testAnAddressThatCannotBeWorkedOutLeavesTheBannerToFindTheFile(): void
    {
        $browser = ['trackerCheck' => ['value' => 'shop']];
        $unknown = static fn (): string => throw new \RuntimeException('No address.');

        self::assertSame($browser, ConsentTrackerCheck::withAddress($browser, $unknown));
        self::assertSame([], ConsentTrackerCheck::withAddress([], $unknown));
        self::assertSame(
            'https://a.example/consent.js?tracker_check=1&min=1',
            ConsentTrackerCheck::withAddress(
                $browser,
                static fn (): string => 'https://a.example/consent.js',
            )['trackerCheck']['file'],
        );
    }

    #[DataProvider('refused')]
    public function testMistakesAreRefusedWithTheSettingsName(array $settings, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        ConsentManager::validate($settings, 'Shop');
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function refused(): iterable
    {
        $check = static fn (array $settings): array => ['tracker_check' => $settings];
        yield 'unknown vendor' => [['trackers' => [['vendor' => 'nobody']]], '.trackers[0] needs'];
        yield 'tracker key' => [['trackers' => [['id' => 'x']]], '.trackers[0] must be a mapping'];
        yield 'http link' => [
            ['trackers' => [['vendor' => 'youtube', 'url' => 'http://x.example']]],
            '.trackers[0].url',
        ];
        yield 'short row' => [['declaration' => [['name' => '_ga']]], '.declaration[0] must have'];
        yield 'category' => [
            ['declaration' => [['category' => 'Marketing!'] + self::ROW]],
            '.declaration[0].category',
        ];
        yield 'value off' => [$check(['value' => 'off']), '.tracker_check.value must be'];
        yield 'value spaces' => [$check(['value' => 'a b']), '.tracker_check.value must be'];
        yield 'host' => [$check(['expected' => ['com']]), '.tracker_check.expected entries'];
        yield 'wide cookie' => [
            $check(['match' => [['tracker' => 'A', 'cookies' => ['a*']]]]),
            '.match[0].cookies entries',
        ];
        yield 'empty match' => [$check(['match' => [['tracker' => 'A']]]), 'needs hosts, cookies'];
        yield 'days' => [['consent_lifetime_days' => 366], '.consent_lifetime_days must be'];
        yield 'days text' => [['consent_lifetime_days' => '30'], '.consent_lifetime_days must be'];
        yield 'revision' => [['revision' => str_repeat('a', 65)], '.revision'];
    }

    /**
     * @param array<string, mixed> $settings
     * @return array<string, mixed>
     */
    private function browser(array $settings): array
    {
        return ConsentManager::toBrowserConfig(ConsentManager::validate($settings, 'Shop'));
    }
}
