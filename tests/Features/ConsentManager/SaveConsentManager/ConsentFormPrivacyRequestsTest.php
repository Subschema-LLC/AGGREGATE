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
        self::assertSame(['enabled' => false, 'provider' => 'grant', 'grant_url' => '', 'site_key' => '', 'formspree_form' => '',
            'kinds' => ['access', 'correct', 'delete', 'opt_out']], ConsentFormPrivacyRequests::values([]));
        $values = ConsentFormPrivacyRequests::values(['privacy_requests' => ['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY, 'kinds' => ['delete']]]);
        self::assertSame(['enabled' => true, 'provider' => 'grant', 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY,
            'formspree_form' => '', 'kinds' => ['delete']], $values);
        $draft = ConsentFormPrivacyRequests::fromSubmission(['enabled' => '0', 'provider' => 'formspree', 'grant_url' => 'http://typed',
            'site_key' => 'gsk_typed', 'formspree_form' => 'https://formspree.io/f/typed', 'kinds' => ['', 'opt_out', 'bogus']], $values);
        self::assertSame(['enabled' => false, 'provider' => 'formspree', 'grant_url' => 'http://typed', 'site_key' => 'gsk_typed',
            'formspree_form' => 'https://formspree.io/f/typed', 'kinds' => ['opt_out']], $draft);
        self::assertSame('grant', ConsentFormPrivacyRequests::fromSubmission(['provider' => 'mailer'], $values)['provider']);
        self::assertSame($values, ConsentFormPrivacyRequests::fromSubmission('malformed', $values));
    }

    public function testOnlyTheChosenProvidersSettingsAreSaved(): void
    {
        $form = ['enabled' => '1', 'provider' => 'formspree', 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY,
            'formspree_form' => ' xyzAbc12 ', 'kinds' => self::ALL];
        self::assertSame(['enabled' => true, 'provider' => 'formspree', 'formspree_form' => 'xyzAbc12'], ConsentFormPrivacyRequests::changes($form, []));
        $form['provider'] = 'grant';
        self::assertSame(['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY],
            ConsentFormPrivacyRequests::changes($form, []), 'GRANT is the default, so provider is not written');
        unset($form['provider']);
        self::assertArrayNotHasKey('formspree_form', ConsentFormPrivacyRequests::changes($form, []));
        foreach ([['provider' => 'mailer'], ['provider' => ['formspree']], ['formspree_form' => ['x']]] as $malformed) {
            try {
                ConsentFormPrivacyRequests::changes($malformed + $form, []);
                self::fail('Accepted '.json_encode($malformed));
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Nothing was saved', $e->getMessage());
            }
        }
    }
}
