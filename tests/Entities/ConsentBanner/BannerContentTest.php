<?php

declare(strict_types=1);

namespace App\Tests\Entities\ConsentBanner;

use App\Entities\ConsentBanner\BannerContent;
use App\Entities\ConsentBanner\RequestFormKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BannerContentTest extends TestCase
{
    private const SCRIPT = 'show('.BannerContent::SETTINGS_MARK.');';

    /** @param array<string, mixed> $settings */
    #[DataProvider('formKeys')]
    public function testServiceKeysAreNeverPartOfTheContent(array $settings, string $key): void
    {
        $content = new BannerContent($settings, self::SCRIPT);

        self::assertStringNotContainsString($key, $content->settingsJson());
        self::assertStringNotContainsString($key, $content->served());
    }

    public static function formKeys(): iterable
    {
        $key = 'gsk_'.str_repeat('ab', 20);
        yield 'built-in, GRANT' => [['privacyRequests' => ['url' => 'https://grant.example/intake/privacy-requests', 'siteKey' => $key, 'kinds' => ['access']]], $key];
        yield 'built-in, Formspree' => [['privacyRequests' => ['provider' => 'formspree', 'url' => 'https://formspree.io/f/abcd1234', 'kinds' => ['access']]], 'abcd1234'];
        yield 'built-in, terms acceptance' => [['termsAcceptance' => ['categories' => ['analytics'], 'grant' => ['url' => 'https://grant.example/intake', 'siteKey' => $key]]], $key];
        yield 'standalone, GRANT' => [['grantUrl' => 'https://grant.example', 'grantSiteKey' => $key], $key];
        yield 'standalone, Formspree' => [['formspreeEndpoint' => 'https://formspree.io/f/abcd1234'], 'abcd1234'];
    }

    public function testTheFormStaysAndAnEmptyKeyStaysEmpty(): void
    {
        $settings = (new BannerContent([
            'privacyRequests' => ['url' => 'https://grant.example/intake/privacy-requests', 'siteKey' => 'gsk_'.str_repeat('ab', 20), 'kinds' => ['delete']],
            'formspreeEndpoint' => '',
        ], self::SCRIPT))->settings;

        self::assertSame(['url' => 'https://grant.example/intake/privacy-requests', 'siteKey' => RequestFormKeys::SITE_KEY, 'kinds' => ['delete']], $settings['privacyRequests']);
        self::assertSame('', $settings['formspreeEndpoint']);
    }

    public function testFingerprintFollowsSettingsAndScriptButNotAKey(): void
    {
        $with = static fn (string $title, string $key, string $script = self::SCRIPT): string => (new BannerContent(
            ['text' => ['title' => $title], 'privacyRequests' => ['siteKey' => $key]],
            $script,
        ))->fingerprint();

        self::assertSame($with('A', 'gsk_1'), $with('A', 'gsk_2'));
        self::assertNotSame($with('A', 'gsk_1'), $with('B', 'gsk_1'));
        self::assertNotSame($with('A', 'gsk_1'), $with('A', 'gsk_1', self::SCRIPT.' '));
    }

    public function testTurningTheTrackerCheckOnIsNotANewVersion(): void
    {
        $settings = ['text' => ['title' => 'A']];
        $checked = new BannerContent($settings + ['trackerCheck' => ['value' => 'tester-value', 'tags' => []]], self::SCRIPT);

        self::assertSame($settings, $checked->settings);
        self::assertSame((new BannerContent($settings, self::SCRIPT))->fingerprint(), $checked->fingerprint());
    }

    public function testAScriptMarksItsSettingsOnce(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new BannerContent([], 'show();');
    }
}
