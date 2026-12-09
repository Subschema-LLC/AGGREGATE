<?php

declare(strict_types=1);

namespace App\Tests\Integrations\WebsiteScope;

use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\SettingSource;
use App\Features\WebsiteScope\DescribeScopeSettings\DescribeScopeSettings;
use App\Features\WebsiteScope\ResetScopeSettings\ResetScopeSettings;
use App\Features\WebsiteScope\SaveScopeSettings\SaveScopeSettings;
use App\Integrations\WebsiteScope\CatalogScopeOverrides;
use App\Integrations\WebsiteScope\CatalogScopeTree;
use App\Integrations\WebsiteScope\CollectionScopeValues;
use App\Integrations\WebsiteScope\ModelScopeValues;
use App\Service\AggregateConfigLoader;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeCatalog;
use App\Service\WebsiteScopeEditor;
use App\Service\WebsiteScopeResolver;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Yaml\Yaml;

/**
 * Collection controls for a website and its group, as the page saves, resets
 * and labels them: only a changed field is saved, and every field says where
 * its value comes from.
 */
final class CollectionScopeSettingsTest extends TestCase
{
    private const TOKEN = 'store-token';

    private string $projectDir;

    private ScopeId $group;

    private ScopeId $website;

    protected function setUp(): void
    {
        $suffix = bin2hex(random_bytes(6));
        $this->projectDir = sys_get_temp_dir().'/aggregate-scope-settings-'.$suffix;
        mkdir($this->projectDir.'/config', 0700, true);
        $this->deployment(['anonymous_tracking_enabled' => true, 'bot_traffic' => 'label']);
        file_put_contents($this->projectDir.'/config/websites.yaml', Yaml::dump(['websites' => [
            ['name' => 'Store', 'domain' => 'store.example', 'token' => self::TOKEN],
        ]]));
        $catalog = new WebsiteScopeCatalog($this->projectDir, 'test');
        $groupId = $catalog->createGroup('Shop');
        $catalog->assign(self::TOKEN, $groupId);
        $this->group = ScopeId::group($groupId);
        $this->website = ScopeId::website(WebsiteConfigManager::idForToken(self::TOKEN));
        $overrides = $this->overrides();
        $overrides->change($this->group, ['google_consent_mode' => 'updates'], []);
        $overrides->change($this->website, ['bot_traffic' => 'drop'], []);
    }

    protected function tearDown(): void
    {
        unset($_SERVER['ANONYMOUS_GEO_ENABLED']);
        (new Filesystem())->remove($this->projectDir);
    }

    public function testAnUntouchedFormSavesNothing(): void
    {
        $message = $this->save()->collectionForm($this->website, $this->post($this->website));

        self::assertSame('Nothing changed, so nothing was saved for Store.', $message);
        self::assertSame(['bot_traffic' => 'drop'], $this->overrides()->own($this->website));
    }

    public function testOnlyTheChangedFieldIsSaved(): void
    {
        $post = $this->post($this->website);
        $post['anonymous_excluded_paths'] = "/private\n/account/*";

        $message = $this->save()->collectionForm($this->website, $post);

        self::assertSame('Saved for Store: Excluded paths.', $message);
        self::assertSame([
            'anonymous_excluded_paths' => ['/private', '/account/*'],
            'bot_traffic' => 'drop',
        ], $this->sorted($this->overrides()->own($this->website)));
    }

    public function testAChangeToAllWebsitesWhileThePageIsOpenIsNotCopied(): void
    {
        $post = $this->post($this->website);
        $this->deployment(['anonymous_tracking_enabled' => false, 'bot_traffic' => 'label']);

        $this->save()->collectionForm($this->website, $post);

        self::assertSame(['bot_traffic' => 'drop'], $this->overrides()->own($this->website));
    }

    public function testAPageWithoutWhatItShowedSavesNothing(): void
    {
        $post = $this->post($this->website);
        unset($post[SaveScopeSettings::SHOWN]);

        try {
            $this->save()->collectionForm($this->website, $post);
            self::fail('A post without the values it showed was saved.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('Nothing was saved', $e->getMessage());
        }
        self::assertSame(['bot_traffic' => 'drop'], $this->overrides()->own($this->website));
    }

    public function testEachSettingSaysWhereItsValueComesFrom(): void
    {
        $website = $this->describe()->collection($this->website);
        $sources = $website['sources'];

        self::assertSame('Set for this website', $sources['bot_traffic']->text);
        self::assertTrue($sources['bot_traffic']->canReset());
        self::assertSame('From Shop (group)', $sources['google_consent_mode']->text);
        self::assertSame(SettingSource::ALL_WEBSITES, $sources['anonymous_tracking_enabled']->kind);
        self::assertFalse($sources['anonymous_tracking_enabled']->canReset());
        self::assertSame(['Bot traffic'], $website['own']);

        $group = $this->describe()->collection($this->group)['sources'];
        self::assertSame('Set for this group', $group['google_consent_mode']->text);
        self::assertSame('1 website sets its own value', $group['bot_traffic']->websitesNote());
    }

    public function testAValueEqualToTheBroaderOneIsLabeled(): void
    {
        $this->overrides()->change($this->website, ['google_consent_mode' => 'updates'], []);

        $sources = $this->describe()->collection($this->website)['sources'];

        self::assertSame(
            'Set for this website, same as Shop (group)',
            $sources['google_consent_mode']->text,
        );
    }

    public function testASettingAnEnvironmentVariableSetsIsLabeledAndNotSaved(): void
    {
        $_SERVER['ANONYMOUS_GEO_ENABLED'] = '1';
        $post = $this->post($this->website);
        $post['anonymous_geo_enabled'] = '0';

        $sources = $this->describe()->collection($this->website)['sources'];
        $message = $this->save()->collectionForm($this->website, $post);

        self::assertSame(SettingSource::ENVIRONMENT, $sources['anonymous_geo_enabled']->kind);
        self::assertSame('Nothing changed, so nothing was saved for Store.', $message);
        self::assertSame(['bot_traffic' => 'drop'], $this->overrides()->own($this->website));
    }

    public function testResetMakesASettingFollowTheGroupAgain(): void
    {
        $message = $this->reset()->collectionForm($this->website, 'bot_traffic');

        self::assertSame('Reset for Store: Bot traffic. It now follows Shop.', $message);
        self::assertSame([], $this->overrides()->own($this->website));
        self::assertSame(
            'Nothing to reset: Store already follows the broader setting.',
            $this->reset()->collectionForm($this->website, ResetScopeSettings::ALL),
        );
    }

    public function testResetRefusesASettingThatCannotVaryByWebsite(): void
    {
        $this->expectExceptionMessage('That setting cannot vary by website.');

        $this->reset()->collectionForm($this->website, 'tracking_retry_enabled');
    }

    /**
     * The fields the page posts when nobody changes anything.
     *
     * @return array<string, string>
     */
    private function post(ScopeId $scope): array
    {
        $values = $this->values();

        return [
            ...$values->toForm($values->effective($scope)),
            SaveScopeSettings::SHOWN => $this->describe()->collection($scope)['shown'],
        ];
    }

    /** @param array<string, mixed> $settings */
    private function deployment(array $settings): void
    {
        file_put_contents($this->projectDir.'/config/aggregate.yaml', Yaml::dump($settings));
    }

    private function overrides(): CatalogScopeOverrides
    {
        return new CatalogScopeOverrides($this->catalog());
    }

    private function tree(): CatalogScopeTree
    {
        return new CatalogScopeTree($this->catalog(), new WebsiteConfigManager($this->projectDir));
    }

    private function values(): CollectionScopeValues
    {
        $loader = new AggregateConfigLoader($this->projectDir, 'test');

        return new CollectionScopeValues($loader, $this->editor($loader), $this->tree());
    }

    private function model(): ModelScopeValues
    {
        $loader = new AggregateConfigLoader($this->projectDir, 'test');

        return new ModelScopeValues($loader, $this->editor($loader), $this->tree());
    }

    private function editor(AggregateConfigLoader $loader): WebsiteScopeEditor
    {
        return new WebsiteScopeEditor(
            $this->catalog(),
            new WebsiteScopeResolver($loader, $this->catalog()),
            new WebsiteConfigManager($this->projectDir),
            $loader,
            $this->overrides(),
        );
    }

    private function save(): SaveScopeSettings
    {
        return new SaveScopeSettings($this->overrides(), $this->values(), $this->tree());
    }

    private function reset(): ResetScopeSettings
    {
        return new ResetScopeSettings($this->overrides(), $this->tree(), $this->model());
    }

    private function describe(): DescribeScopeSettings
    {
        return new DescribeScopeSettings($this->overrides(), $this->tree(), $this->values(), $this->model());
    }

    private function catalog(): WebsiteScopeCatalog
    {
        return new WebsiteScopeCatalog($this->projectDir, 'test');
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, mixed>
     */
    private function sorted(array $values): array
    {
        ksort($values);

        return $values;
    }
}
