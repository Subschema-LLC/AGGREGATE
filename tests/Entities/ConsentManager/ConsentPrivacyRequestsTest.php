<?php

declare(strict_types=1);

namespace App\Tests\Entities\ConsentManager;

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

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidSettings(): iterable
    {
        $on = ['enabled' => true, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY];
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
