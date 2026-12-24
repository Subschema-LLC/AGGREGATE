<?php

declare(strict_types=1);

namespace App\Tests\Features\ConsentManager\SaveConsentManager;

use App\Features\ConsentManager\SaveConsentManager\ConsentFormListings;
use App\Features\ConsentManager\SaveConsentManager\ConsentFormRenewal;
use App\Features\ConsentManager\SaveConsentManager\ConsentFormRows;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsentFormListingsTest extends TestCase
{
    public function testAFieldTheFormDoesNotSendIsLeftAlone(): void
    {
        self::assertSame([], ConsentFormListings::changes([]));
        self::assertSame([], ConsentFormRenewal::changes([], []));
    }

    public function testRowsKeepTheirValuesThroughTheFormAndBack(): void
    {
        $consent = [
            'trackers' => [
                ['vendor' => 'meta-pixel'],
                ['name' => 'GA | shop', 'category' => 'analytics', 'vendor' => 'ga'],
            ],
            'declaration' => [[
                'name' => '_ga', 'provider' => 'Google', 'category' => 'analytics',
                'purpose' => 'Counts | visits', 'duration' => '2 years',
            ]],
            'tracker_check' => [
                'value' => 'check', 'site_hosts' => ['a.example', 'b.example'],
                'match' => [['tracker' => 'GA | shop', 'cookies' => ['_ga_*']]],
            ],
        ];

        self::assertSame(
            $consent,
            ConsentFormListings::changes(ConsentFormListings::values($consent)),
        );
    }

    #[DataProvider('refused')]
    public function testMalformedFieldsAreRefused(\Closure $changes, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);
        $changes();
    }

    public static function refused(): iterable
    {
        yield 'too many columns' => [
            static fn () => ConsentFormRows::parse("a\nb | c | d", ['one', 'two'], 'list'),
            'Row 2 of the list has more than 2 columns: one | two.',
        ];
        yield 'not text' => [
            static fn () => ConsentFormListings::changes(['trackers' => ['a']]),
            'The tracker list must be text',
        ];
        yield 'unknown check field' => [
            static fn () => ConsentFormListings::changes(['tracker_check' => ['on' => '1']]),
            'The tracker check settings were malformed.',
        ];
        yield 'days' => [
            static fn () => ConsentFormRenewal::changes(['consent_lifetime_days' => '1.5'], []),
            'Ask again after must be a whole number of days.',
        ];
        yield 'terms' => [
            static fn () => ConsentFormRenewal::changes(['terms_acceptance' => 'on'], []),
            'The terms acceptance settings were malformed.',
        ];
    }

    public function testTermsAcceptanceKeepsTheCategoriesTheYamlNames(): void
    {
        $saved = ['terms_acceptance' => ['enabled' => true, 'categories' => ['functional']]];

        self::assertSame(
            ['terms_acceptance' => [
                'enabled' => true, 'categories' => ['functional'], 'send_to_grant' => true,
            ]],
            ConsentFormRenewal::changes(
                ['terms_acceptance' => ['enabled' => '1', 'send_to_grant' => '1']],
                $saved,
            ),
        );
    }
}
