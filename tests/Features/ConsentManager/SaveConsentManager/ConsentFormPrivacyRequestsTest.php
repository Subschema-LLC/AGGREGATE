<?php

declare(strict_types=1);

namespace App\Tests\Features\ConsentManager\SaveConsentManager;

use App\Features\ConsentManager\SaveConsentManager\ConsentFormPrivacyRequests;
use PHPUnit\Framework\TestCase;

final class ConsentFormPrivacyRequestsTest extends TestCase
{
    private const KEY = 'gsk_0123456789abcdef0123456789abcdef01234567';
    private const ALL = ['', 'access', 'correct', 'delete', 'opt_out'];

    public function testAFormLeftAtItsDefaultsRemovesTheMapping(): void
    {
        self::assertNull(ConsentFormPrivacyRequests::changes(['enabled' => '0', 'grant_url' => ' ', 'site_key' => '', 'kinds' => self::ALL], []));
        self::assertNull(ConsentFormPrivacyRequests::changes(['enabled' => '0', 'kinds' => ['']], []), 'no kinds while off keeps the default ones');
    }

    public function testAddressAndKeyAreKeptWhileTheFormIsOffAndDefaultKindsAreNotSaved(): void
    {
        $form = ['enabled' => '0', 'grant_url' => ' https://grant.example.test ', 'site_key' => self::KEY, 'kinds' => self::ALL];
        self::assertSame(['grant_url' => 'https://grant.example.test', 'site_key' => self::KEY], ConsentFormPrivacyRequests::changes($form, []));
        $form['enabled'] = '1';
        $form['kinds'] = ['', 'delete', 'access'];
        self::assertSame(['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY, 'kinds' => ['delete', 'access']],
            ConsentFormPrivacyRequests::changes($form, []));
        $form['kinds'] = [''];
        self::assertSame([], ConsentFormPrivacyRequests::changes($form, [])['kinds'], 'the entity rejects no kinds while on');
    }

    public function testASavedOrderOfKindsIsKeptWhileTheSameKindsStayChosen(): void
    {
        $saved = ['privacy_requests' => ['enabled' => true, 'kinds' => ['opt_out', 'access']]];
        $changes = ConsentFormPrivacyRequests::changes(['enabled' => '1', 'kinds' => ['', 'access', 'opt_out']], $saved);
        self::assertSame(['opt_out', 'access'], $changes['kinds']);
        $saved['privacy_requests']['kinds'] = ['opt_out', 'delete', 'correct', 'access'];
        self::assertArrayHasKey('kinds', ConsentFormPrivacyRequests::changes(['enabled' => '1', 'kinds' => self::ALL], $saved));
    }

    public function testMalformedSubmissionsSaveNothing(): void
    {
        foreach (['on', ['enabled' => 'yes'], ['enabled' => '1', 'other' => 'x'], ['grant_url' => ['x']], ['kinds' => 'access'], ['kinds' => [['access']]]] as $form) {
            try {
                ConsentFormPrivacyRequests::changes($form, []);
                self::fail('Accepted '.json_encode($form));
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Nothing was saved', $e->getMessage());
            }
        }
    }

    public function testValuesShowTheSavedSettingsAndARejectedSubmissionShowsTheEntries(): void
    {
        self::assertSame(['enabled' => false, 'grant_url' => '', 'site_key' => '', 'kinds' => ['access', 'correct', 'delete', 'opt_out']],
            ConsentFormPrivacyRequests::values([]));
        $values = ConsentFormPrivacyRequests::values(['privacy_requests' => ['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY, 'kinds' => ['delete']]]);
        self::assertSame(['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY, 'kinds' => ['delete']], $values);
        $draft = ConsentFormPrivacyRequests::fromSubmission(['enabled' => '0', 'grant_url' => 'http://typed', 'site_key' => 'gsk_typed', 'kinds' => ['', 'opt_out', 'bogus']], $values);
        self::assertSame(['enabled' => false, 'grant_url' => 'http://typed', 'site_key' => 'gsk_typed', 'kinds' => ['opt_out']], $draft);
        self::assertSame($values, ConsentFormPrivacyRequests::fromSubmission('malformed', $values));
    }
}
