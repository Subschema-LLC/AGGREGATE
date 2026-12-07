<?php

declare(strict_types=1);

namespace App\Tests\Features\ConsentManager\SaveConsentManager;

use App\Features\ConsentManager\SaveConsentManager\ConsentForm;
use App\Features\ConsentManager\SaveConsentManager\ConsentFormTrackerList;
use PHPUnit\Framework\TestCase;

final class ConsentFormTrackerListTest extends TestCase
{
    public function testThePreviewGroupsTagManagerAndExternalTagsAsTheBannerDoes(): void
    {
        $consent = ['external_tags' => [
            ['id' => 'chat', 'name' => 'Support chat', 'category' => 'functional'],
            ['id' => 'meta', 'name' => 'Meta Pixel', 'category' => 'marketing'],
        ]];
        $tags = [['name' => 'ads', 'category' => 'marketing'], ['name' => 'log', 'category' => 'none'], ['name' => 'ads', 'category' => 'marketing']];
        self::assertSame([
            ['category' => '', 'tags' => ['log']],
            ['category' => 'analytics', 'tags' => []],
            ['category' => 'marketing', 'tags' => ['ads', 'Meta Pixel']],
            ['category' => 'functional', 'tags' => ['Support chat']],
            ['category' => 'support', 'tags' => []],
        ], ConsentFormTrackerList::groups($consent, ['analytics', 'marketing', 'functional', 'support'], $tags));
    }

    public function testTheTrackerListSwitchIsSavedOnlyWhenOn(): void
    {
        $form = ['enabled' => '1', 'name' => 'Shop', 'tracker_list' => ['enabled' => '1']];
        self::assertSame(['enabled' => true], ConsentForm::changes($form, [])['tracker_list']);
        $form['tracker_list'] = ['enabled' => '0'];
        self::assertNull(ConsentForm::changes($form, [])['tracker_list'], 'off is the default, so the mapping is removed');
        self::assertArrayNotHasKey('tracker_list', ConsentForm::changes(['enabled' => '1', 'name' => 'Shop'], []));
        foreach (['1', ['enabled' => 'yes'], ['enabled' => '1', 'crawl' => '1']] as $malformed) {
            try {
                ConsentForm::changes(['tracker_list' => $malformed] + $form, []);
                self::fail('Accepted '.json_encode($malformed));
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString('Nothing was saved', $e->getMessage());
            }
        }
    }
}
