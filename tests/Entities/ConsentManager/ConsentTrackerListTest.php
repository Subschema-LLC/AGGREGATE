<?php

declare(strict_types=1);

namespace App\Tests\Entities\ConsentManager;

use App\Entities\ConsentManager\ConsentManager;
use App\Entities\ConsentManager\ConsentTrackerList;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsentTrackerListTest extends TestCase
{
    private const TAGS = [
        ['name' => 'ga4-events', 'category' => 'analytics'], ['name' => 'consent-log', 'category' => 'none'],
        ['name' => 'ga4-events', 'category' => 'analytics'], ['name' => 'bad name', 'category' => 'marketing'],
        ['name' => 'ads', 'category' => 'Marketing'], ['name' => 'ads', 'category' => 'marketing'],
    ];

    public function testTheTrackerListIsOffByDefaultAndReachesTheBrowserOnlyWhenOn(): void
    {
        self::assertSame(['enabled' => false], ConsentTrackerList::validate([], 'p'));
        self::assertNull(ConsentTrackerList::toBrowserConfig(['enabled' => false], self::TAGS));
        self::assertNull(ConsentTrackerList::toBrowserConfig([], self::TAGS));
        self::assertSame(['tags' => [
            ['name' => 'ga4-events', 'category' => 'analytics'], ['name' => 'consent-log', 'category' => 'none'],
            ['name' => 'ads', 'category' => 'marketing'],
        ]], ConsentTrackerList::toBrowserConfig(['enabled' => true], self::TAGS), 'malformed and repeated tags are left out');
        self::assertSame(['tags' => []], ConsentTrackerList::toBrowserConfig(['enabled' => true], []));
    }

    public function testTheConsentManagerMappingAcceptsTheTrackerListAndSendsOnlyTagNamesAndCategories(): void
    {
        $validated = ConsentManager::validate(['tracker_list' => ['enabled' => true], 'external_tags' => [
            ['id' => 'chat', 'name' => 'Support chat', 'category' => 'functional'],
        ]], 'Shop');
        self::assertSame(['enabled' => true], $validated['tracker_list']);
        $browser = ConsentManager::toBrowserConfig($validated, [['name' => 'ads', 'category' => 'marketing']]);
        self::assertSame(['tags' => [['name' => 'ads', 'category' => 'marketing']]], $browser['trackerList']);
        self::assertSame([['id' => 'chat', 'name' => 'Support chat', 'category' => 'functional']], $browser['externalTags']);
        $off = ConsentManager::toBrowserConfig(ConsentManager::validate(['tracker_list' => ['enabled' => false]], 'Shop'), self::TAGS);
        self::assertArrayNotHasKey('trackerList', $off);
        self::assertArrayNotHasKey('trackerList', ConsentManager::toBrowserConfig(ConsentManager::validate([], 'Shop'), self::TAGS));
    }

    public function testRegionsCanReplaceTheWordingOfBothExtraViews(): void
    {
        $validated = ConsentManager::validate(['regions' => [['id' => 'eu', 'name' => 'EU', 'text' => [
            'tracker_list_link' => 'Our trackers', 'request_formspree_disclosure' => 'Sent to Formspree.',
        ]]]], 'Shop');
        self::assertSame(['trackerListLink' => 'Our trackers', 'requestFormspreeDisclosure' => 'Sent to Formspree.'],
            ConsentManager::toBrowserConfig($validated)['regions'][0]['text']);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'a boolean' => [true, 'supports only enabled'];
        yield 'a list' => [['enabled'], 'supports only enabled'];
        yield 'unknown key' => [['enabled' => true, 'crawl' => true], 'supports only enabled'];
        yield 'string enabled' => [['enabled' => 'yes'], 'enabled must be a YAML boolean'];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsFailClosed(mixed $settings, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ConsentManager::validate(['tracker_list' => $settings], 'Shop');
    }
}
