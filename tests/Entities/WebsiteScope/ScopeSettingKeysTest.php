<?php

declare(strict_types=1);

namespace App\Tests\Entities\WebsiteScope;

use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Service\BotTrafficSettings;
use App\Service\CollectionProfile;
use App\Service\CustomDataSettings;
use App\Service\ScopeKeys;
use PHPUnit\Framework\TestCase;

/**
 * The scope settings are written out in the core, which cannot read the older
 * setting classes, so these checks keep the two spellings of each key in step.
 */
final class ScopeSettingKeysTest extends TestCase
{
    public function testKeysMatchTheSettingClassesThatOwnThem(): void
    {
        $sections = ScopeSettingKeys::COLLECTION_SECTIONS;
        self::assertSame([CollectionProfile::KEY], $sections['profile']);
        self::assertSame(
            [CustomDataSettings::GOOGLE_CONSENT_MODE_KEY],
            ScopeSettingKeys::COLLECTION_SECTIONS['consent'],
        );
        self::assertSame(
            [BotTrafficSettings::KEY, BotTrafficSettings::USER_AGENTS_KEY],
            ScopeSettingKeys::COLLECTION_SECTIONS['bots'],
        );
        self::assertSame([
            CustomDataSettings::PROPERTIES_KEY,
            CustomDataSettings::MAPPINGS_KEY,
            CustomDataSettings::PAGE_SEQUENCE_ENABLED_KEY,
            CustomDataSettings::PAGE_SEQUENCE_METHOD_KEY,
            CustomDataSettings::QUERY_PERSISTENCE_KEY,
        ], ScopeSettingKeys::MODEL);
    }

    public function testOlderKeyListsReadTheSameLists(): void
    {
        self::assertSame(ScopeSettingKeys::COLLECTION_SECTIONS, ScopeKeys::collectionGroups());
        self::assertSame(ScopeSettingKeys::MODEL, ScopeKeys::modelKeys());
        self::assertSame(ScopeSettingKeys::all(), ScopeKeys::allowed());
    }

    public function testEachCollectionKeyNamesItsSection(): void
    {
        self::assertSame('geography', ScopeSettingKeys::sectionOf('anonymous_geo_level'));
        self::assertSame('tracking', ScopeSettingKeys::sectionOf('anonymous_excluded_paths'));
        self::assertNull(ScopeSettingKeys::sectionOf('custom_data_properties'));
        self::assertNull(ScopeSettingKeys::sectionOf('branding'));
        self::assertCount(9, ScopeSettingKeys::collection());
    }

    public function testOnlyScopeSettingsAreScopeSettings(): void
    {
        self::assertTrue(ScopeSettingKeys::isScopeSetting('bot_traffic'));
        self::assertTrue(ScopeSettingKeys::isScopeSetting('page_sequence_method'));
        self::assertFalse(ScopeSettingKeys::isScopeSetting('data_retention_days'));
    }
}
