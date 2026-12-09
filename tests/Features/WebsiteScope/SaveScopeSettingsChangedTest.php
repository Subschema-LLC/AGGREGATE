<?php

declare(strict_types=1);

namespace App\Tests\Features\WebsiteScope;

use App\Features\WebsiteScope\SaveScopeSettings\SaveScopeSettings;
use PHPUnit\Framework\TestCase;

/**
 * Which submitted settings a save writes: those that differ from what the
 * page showed, unless an environment variable sets them.
 */
final class SaveScopeSettingsChangedTest extends TestCase
{
    public function testOnlyChangedSettingsAreKept(): void
    {
        $submitted = ['bot_traffic' => 'drop', 'anonymous_geo_enabled' => false];
        $shown = ['bot_traffic' => 'label', 'anonymous_geo_enabled' => false];
        $changed = SaveScopeSettings::changed(
            [...$submitted, 'collection_profile' => 'strict'],
            [...$shown, 'collection_profile' => 'standard'],
            ['collection_profile'],
        );

        self::assertSame(['bot_traffic' => 'drop'], $changed);
    }

    public function testAValueThePageShowedAsInvalidIsSaved(): void
    {
        $changed = SaveScopeSettings::changed(
            ['google_consent_mode' => 'all'],
            ['google_consent_mode' => null],
            [],
        );

        self::assertSame(['google_consent_mode' => 'all'], $changed);
    }

    public function testListsCompareInOrder(): void
    {
        $changed = SaveScopeSettings::changed(
            ['anonymous_excluded_paths' => ['/b', '/a']],
            ['anonymous_excluded_paths' => ['/a', '/b']],
            [],
        );

        self::assertSame(['anonymous_excluded_paths' => ['/b', '/a']], $changed);
    }
}
