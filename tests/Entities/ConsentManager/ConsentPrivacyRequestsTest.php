<?php

declare(strict_types=1);

namespace App\Tests\Entities\ConsentManager;

use App\Entities\ConsentManager\ConsentFormspreeForm;
use App\Entities\ConsentManager\ConsentManager;
use App\Entities\ConsentManager\ConsentPrivacyRequests;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsentPrivacyRequestsTest extends TestCase
{
    private const KEY = 'gsk_0123456789abcdef0123456789abcdef01234567';

    public function testTheFormIsOffByDefaultAndReachesTheBrowserOnlyWhenOn(): void
    {
        self::assertSame(['enabled' => false], ConsentPrivacyRequests::validate([], 'p'));
        $off = ConsentPrivacyRequests::validate(['grant_url' => 'https://grant.example.test', 'site_key' => self::KEY], 'p');
        self::assertNull(ConsentPrivacyRequests::toBrowserConfig($off));
        self::assertNull(ConsentPrivacyRequests::toBrowserConfig([]));

        $on = ConsentPrivacyRequests::validate(['enabled' => true, 'grant_url' => ' https://grant.example.test/crm// ', 'site_key' => self::KEY], 'p');
        self::assertSame(['enabled' => true, 'grant_url' => 'https://grant.example.test/crm', 'site_key' => self::KEY], $on);
        self::assertSame([
            'url' => 'https://grant.example.test/crm/intake/privacy-requests',
            'siteKey' => self::KEY,
            'kinds' => ['access', 'correct', 'delete', 'opt_out'],
        ], ConsentPrivacyRequests::toBrowserConfig($on));
    }

    public function testTheConsentManagerMappingAcceptsAndProjectsPrivacyRequests(): void
    {
        $validated = ConsentManager::validate(['privacy_requests' => [
            'enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY, 'kinds' => ['opt_out', 'access'],
        ]], 'Shop');
        self::assertSame(['opt_out', 'access'], $validated['privacy_requests']['kinds']);
        self::assertSame(['opt_out', 'access'], ConsentManager::toBrowserConfig($validated)['privacyRequests']['kinds']);
        self::assertArrayNotHasKey('privacyRequests', ConsentManager::toBrowserConfig(ConsentManager::validate([], 'Shop')));
    }

    public function testAFormspreeFormNeedsOnlyItsFormIdAndReachesTheBrowserAsAFormspreeAddress(): void
    {
        $on = ConsentPrivacyRequests::validate(['enabled' => true, 'provider' => 'formspree', 'formspree_form' => ' xyzAbc12 ',
            'grant_url' => '', 'site_key' => '', 'kinds' => ['delete']], 'p');
        self::assertSame(['enabled' => true, 'provider' => 'formspree', 'formspree_form' => 'xyzAbc12', 'kinds' => ['delete']], $on);
        $browser = ConsentPrivacyRequests::toBrowserConfig($on);
        self::assertSame(['provider' => 'formspree', 'url' => 'https://formspree.io/f/xyzAbc12', 'kinds' => ['delete']], $browser);
        self::assertMatchesRegularExpression(ConsentFormspreeForm::FORM_URL_PATTERN, $browser['url']);
        self::assertNull(ConsentPrivacyRequests::toBrowserConfig(['enabled' => false] + $on));
        self::assertSame(['enabled' => false, 'provider' => 'formspree'], ConsentPrivacyRequests::validate(['provider' => 'formspree'], 'p'));
    }

    public function testGrantStaysTheDefaultProviderAndItsBrowserConfigIsUnchanged(): void
    {
        $settings = ['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY];
        $explicit = ConsentPrivacyRequests::validate(['provider' => 'grant'] + $settings, 'p');
        self::assertSame($settings, $explicit, 'the default provider is not written back');
        self::assertSame(['url', 'siteKey', 'kinds'], array_keys(ConsentPrivacyRequests::toBrowserConfig($explicit)));
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidSettings(): iterable
    {
        $on = ['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY];
        $formspree = ['enabled' => true, 'provider' => 'formspree', 'formspree_form' => 'xyzAbc12'];
        foreach (['mailchimp', 'Formspree', '', true, ['grant']] as $provider) {
            yield 'provider '.json_encode($provider) => [['provider' => $provider] + $on, 'provider must be grant or formspree'];
        }
        yield 'GRANT address with Formspree' => [['grant_url' => 'https://grant.example.test'] + $formspree, 'grant_url applies only to provider grant'];
        yield 'site key with Formspree' => [['site_key' => self::KEY] + $formspree, 'site_key applies only to provider grant'];
        yield 'form ID with GRANT' => [['formspree_form' => 'xyzAbc12'] + $on, 'formspree_form applies only to provider formspree'];
        yield 'Formspree enabled without a form' => [['enabled' => true, 'provider' => 'formspree'], 'needs formspree_form while enabled'];
        foreach (['https://formspree.io/f/xyzAbc12', 'xyz-abc', 'xyz abc', str_repeat('a', 41), 'f/abc', 12345678] as $form) {
            yield 'form ID '.json_encode($form) => [['formspree_form' => $form] + $formspree, 'formspree_form must be the Formspree form ID only'];
        }
        yield 'not a mapping' => [['access'], 'supports only'];
        yield 'unknown key' => [['enabled' => false, 'endpoint' => 'x'], 'supports only'];
        yield 'string enabled' => [['enabled' => 'true'], 'enabled must be a YAML boolean'];
        yield 'enabled without an address' => [['enabled' => true, 'site_key' => self::KEY], 'needs grant_url and site_key'];
        yield 'enabled without a key' => [['enabled' => true, 'grant_url' => 'https://grant.example.test'], 'needs grant_url and site_key'];
        foreach (['http://grant.example.test', 'https://user:pass@grant.example.test', 'https://grant.example.test/?site=1',
            'https://grant.example.test/#intake', 'https://grant example.test', 'grant.example.test', 'https://', '/intake'] as $url) {
            yield 'address '.$url => [['grant_url' => $url] + $on, 'grant_url must be empty or an absolute HTTPS URL'];
        }
        foreach (['gsk_short', strtoupper(self::KEY), 'gsk_'.str_repeat('g', 40), self::KEY.'0', 42] as $key) {
            yield 'key '.json_encode($key) => [['site_key' => $key] + $on, 'site_key must be the site key from GRANT'];
        }
        foreach ([[], ['refund'], ['access', 'access'], 'access', ['a' => 'access'], [['access']]] as $kinds) {
            yield 'kinds '.json_encode($kinds) => [['kinds' => $kinds] + $on, 'kinds must list at least one'];
        }
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsFailClosed(mixed $settings, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ConsentManager::validate(['privacy_requests' => $settings], 'Shop');
    }
}
