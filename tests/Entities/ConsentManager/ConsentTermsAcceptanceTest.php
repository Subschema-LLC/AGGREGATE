<?php

declare(strict_types=1);

namespace App\Tests\Entities\ConsentManager;

use App\Entities\ConsentManager\ConsentManager;
use App\Entities\ConsentManager\ConsentTermsAcceptance;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsentTermsAcceptanceTest extends TestCase
{
    private const KEY = 'gsk_0123456789abcdef0123456789abcdef01234567';

    public function testItIsOffByDefaultAndReachesTheBrowserOnlyWhenOn(): void
    {
        self::assertSame(['enabled' => false], ConsentTermsAcceptance::validate([], 'p'));
        self::assertNull(ConsentTermsAcceptance::toBrowserConfig([], []));
        self::assertNull(ConsentTermsAcceptance::toBrowserConfig(['enabled' => false, 'categories' => ['ads']], []));
        self::assertSame(['categories' => ['analytics']], ConsentTermsAcceptance::toBrowserConfig(['enabled' => true], []));
        self::assertArrayNotHasKey('termsAcceptance', ConsentManager::toBrowserConfig(ConsentManager::validate([], 'Shop')));
    }

    public function testTheConsentManagerMappingSendsTheCategoriesAndTheGrantIntake(): void
    {
        $validated = ConsentManager::validate([
            'privacy_requests' => ['enabled' => true, 'grant_url' => 'https://grant.example.test/crm/', 'site_key' => self::KEY],
            'terms_acceptance' => ['enabled' => true, 'categories' => ['analytics', 'functional'], 'send_to_grant' => true],
        ], 'Shop');
        self::assertSame(
            ['enabled' => true, 'categories' => ['analytics', 'functional'], 'send_to_grant' => true],
            $validated['terms_acceptance'],
        );
        self::assertSame([
            'categories' => ['analytics', 'functional'],
            'grant' => ['url' => 'https://grant.example.test/crm/intake/consent-records', 'siteKey' => self::KEY],
        ], ConsentManager::toBrowserConfig($validated)['termsAcceptance']);
        $withoutGrant = ConsentManager::validate(['terms_acceptance' => ['enabled' => true]], 'Shop');
        self::assertSame(['categories' => ['analytics']], ConsentManager::toBrowserConfig($withoutGrant)['termsAcceptance']);
    }

    public function testSendingToGrantNeedsThePrivacyRequestFormOnWithGrant(): void
    {
        foreach ([[], ['enabled' => false, 'grant_url' => 'https://grant.example.test', 'site_key' => self::KEY],
            ['enabled' => true, 'provider' => 'formspree', 'formspree_form' => 'xyzAbc12']] as $privacyRequests) {
            try {
                ConsentManager::validate(['privacy_requests' => $privacyRequests,
                    'terms_acceptance' => ['enabled' => true, 'send_to_grant' => true]], 'Shop');
                self::fail('send_to_grant was accepted without GRANT: '.json_encode($privacyRequests));
            } catch (\InvalidArgumentException $error) {
                self::assertStringContainsString('send_to_grant needs privacy_requests turned on with GRANT', $error->getMessage());
            }
        }
        $off = ConsentManager::validate(['terms_acceptance' => ['enabled' => false, 'send_to_grant' => true]], 'Shop');
        self::assertSame(['enabled' => false, 'send_to_grant' => true], $off['terms_acceptance'], 'an unused setting is kept, not checked');
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'a boolean' => [true, 'supports only enabled, categories, send_to_grant'];
        yield 'a list' => [['enabled'], 'supports only enabled, categories, send_to_grant'];
        yield 'unknown key' => [['enabled' => true, 'email' => true], 'supports only enabled, categories, send_to_grant'];
        yield 'string enabled' => [['enabled' => 'yes'], 'enabled must be a YAML boolean'];
        yield 'string send_to_grant' => [['enabled' => true, 'send_to_grant' => 1], 'send_to_grant must be a YAML boolean'];
        yield 'bad category' => [['enabled' => true, 'categories' => ['Ads']], 'category names'];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsFailClosed(mixed $settings, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ConsentManager::validate(['terms_acceptance' => $settings], 'Shop');
    }
}
