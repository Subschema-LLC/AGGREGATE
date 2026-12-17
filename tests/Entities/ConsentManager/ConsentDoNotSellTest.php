<?php

declare(strict_types=1);

namespace App\Tests\Entities\ConsentManager;

use App\Entities\ConsentManager\ConsentDoNotSell;
use App\Entities\ConsentManager\ConsentManager;
use App\Features\ConsentManager\SaveConsentManager\ConsentForm;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConsentDoNotSellTest extends TestCase
{
    public function testTheViewIsOffByDefaultAndReachesTheBrowserOnlyWhenOn(): void
    {
        self::assertSame(['enabled' => false], ConsentDoNotSell::validate([], 'p'));
        self::assertNull(ConsentDoNotSell::toBrowserConfig([]));
        self::assertNull(ConsentDoNotSell::toBrowserConfig(['enabled' => false, 'categories' => ['ads']]));
        self::assertSame(['categories' => ['marketing', 'advertising']], ConsentDoNotSell::toBrowserConfig(['enabled' => true]));
        self::assertSame(['categories' => []], ConsentDoNotSell::toBrowserConfig(['enabled' => true, 'categories' => []]));
    }

    public function testTheConsentManagerMappingSendsTheCategoriesTheViewTurnsOff(): void
    {
        $validated = ConsentManager::validate(['do_not_sell' => ['enabled' => true, 'categories' => ['ads', 'ads']]], 'Shop');
        self::assertSame(['enabled' => true, 'categories' => ['ads']], $validated['do_not_sell']);
        self::assertSame(['categories' => ['ads']], ConsentManager::toBrowserConfig($validated)['doNotSell']);
        self::assertArrayNotHasKey('doNotSell', ConsentManager::toBrowserConfig(ConsentManager::validate([], 'Shop')));
        $json = json_encode(ConsentManager::toBrowserConfig(ConsentManager::validate(['do_not_sell' => ['enabled' => true, 'categories' => []]], 'Shop')));
        self::assertStringContainsString('"doNotSell":{"categories":[]}', (string) $json, 'an object, so the banner accepts it');
    }

    public function testTheCategoriesLineMustSayWhereTheCategoriesGo(): void
    {
        $validated = ConsentManager::validate(['text' => ['do_not_sell_categories' => 'Off: {categories}.']], 'Shop');
        self::assertSame('Off: {categories}.', ConsentManager::toBrowserConfig($validated)['text']['doNotSellCategories']);
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('must contain {categories}');
        ConsentManager::validate(['text' => ['do_not_sell_categories' => 'Off.']], 'Shop');
    }

    public function testTheFormSwitchKeepsTheCategoriesTheYamlNames(): void
    {
        $form = ['enabled' => '1', 'name' => 'Shop', 'do_not_sell' => ['enabled' => '1']];
        self::assertSame(['enabled' => true], ConsentForm::changes($form, [])['do_not_sell']);
        $saved = ['do_not_sell' => ['enabled' => false, 'categories' => ['ads']]];
        self::assertSame(['enabled' => true, 'categories' => ['ads']], ConsentForm::changes($form, $saved)['do_not_sell']);
        $form['do_not_sell'] = ['enabled' => '0'];
        self::assertNull(ConsentForm::changes($form, $saved)['do_not_sell'], 'off is the default, so the mapping is removed');
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('The Do Not Sell setting was malformed');
        ConsentForm::changes(['do_not_sell' => ['enabled' => 'yes']] + $form, []);
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function invalidSettings(): iterable
    {
        yield 'a boolean' => [true, 'supports only enabled, categories'];
        yield 'a list' => [['enabled'], 'supports only enabled, categories'];
        yield 'unknown key' => [['enabled' => true, 'regions' => ['ca']], 'supports only enabled, categories'];
        yield 'string enabled' => [['enabled' => 'yes'], 'enabled must be a YAML boolean'];
        yield 'bad category' => [['enabled' => true, 'categories' => ['Ads']], 'category names'];
    }

    #[DataProvider('invalidSettings')]
    public function testInvalidSettingsFailClosed(mixed $settings, string $message): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        ConsentManager::validate(['do_not_sell' => $settings], 'Shop');
    }
}
