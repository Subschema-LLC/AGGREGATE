<?php

declare(strict_types=1);

namespace App\Tests\Integrations\WebsiteScope;

use App\Entities\WebsiteScope\ScopeId;
use App\Features\WebsiteScope\DescribeScopeSettings\DescribeScopeSettings;
use App\Features\WebsiteScope\PruneScopeSettings\PruneScopeSettings;
use App\Features\WebsiteScope\ResetScopeSettings\ResetScopeSettings;
use App\Features\WebsiteScope\SaveScopeModel\SaveScopeModel;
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
 * The data model for a website and its group, as the Data model page saves,
 * resets and labels it: one setting at a time, never the whole model.
 */
final class ModelScopeSettingsTest extends TestCase
{
    private const TOKEN = 'store-token';

    private const PLAN = ['description' => 'Plan name.', 'consent_required' => true, 'column' => 'plan'];

    private string $projectDir;

    private ScopeId $group;

    private ScopeId $website;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-model-scope-'.bin2hex(random_bytes(6));
        mkdir($this->projectDir.'/config', 0700, true);
        file_put_contents($this->projectDir.'/config/aggregate.yaml', Yaml::dump([
            'anonymous_tracking_enabled' => true,
        ]));
        file_put_contents($this->projectDir.'/config/websites.yaml', Yaml::dump(['websites' => [
            ['name' => 'Store', 'domain' => 'store.example', 'token' => self::TOKEN],
        ]]));
        $catalog = new WebsiteScopeCatalog($this->projectDir, 'test');
        $groupId = $catalog->createGroup('Shop');
        $catalog->assign(self::TOKEN, $groupId);
        $this->group = ScopeId::group($groupId);
        $this->website = ScopeId::website(WebsiteConfigManager::idForToken(self::TOKEN));
        $this->overrides()->change($this->group, [
            'custom_data_properties' => ['plan' => self::PLAN],
            'query_parameter_mappings' => ['plan' => 'plan'],
        ], []);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testAnUntouchedFormSavesNothing(): void
    {
        $message = $this->save()->form($this->website, $this->shownModel(), $this->shown());

        self::assertSame('Nothing changed, so nothing was saved for Store.', $message);
        self::assertSame([], $this->overrides()->own($this->website));
    }

    public function testAWebsiteCanChangeQueryPersistenceAndKeepTheGroupsPropertyList(): void
    {
        $shown = $this->shown();
        $model = [...$this->shownModel(), 'query_parameter_persistence' => 'consented'];

        $message = $this->save()->form($this->website, $model, $shown);

        self::assertSame('Saved for Store: Query value persistence.', $message);
        self::assertSame(['query_parameter_persistence' => 'consented'], $this->overrides()->own($this->website));

        $group = ['plan' => self::PLAN, 'tier' => [...self::PLAN, 'column' => 'tier']];
        $this->overrides()->change($this->group, ['custom_data_properties' => $group], []);
        $properties = $this->model()->effective($this->website)['custom_data_properties'] ?? [];
        self::assertArrayHasKey('tier', $properties, 'The website still follows the group\'s list.');
    }

    public function testADataModelSaveNeverRemovesTheScopesOwnModel(): void
    {
        $own = ['plan' => self::PLAN, 'size' => [...self::PLAN, 'column' => 'size']];
        $this->overrides()->change($this->website, ['custom_data_properties' => $own], []);
        $model = $this->shownModel();
        $model['page_sequence_enabled'] = true;

        $this->save()->form($this->website, $model, $this->shown());

        $saved = $this->overrides()->own($this->website);
        self::assertSame(['custom_data_properties', 'page_sequence_enabled'], array_keys($saved));
        self::assertArrayHasKey('size', $saved['custom_data_properties']);
    }

    public function testAChangeWhileThePageWasOpenIsNotTakenAsTheWebsitesOwn(): void
    {
        $shown = $this->shown();
        $model = $this->shownModel();
        $this->overrides()->change($this->group, ['query_parameter_persistence' => 'always'], []);

        $this->save()->form($this->website, $model, $shown);

        self::assertSame([], $this->overrides()->own($this->website));
    }

    public function testAMappingToAPropertyTheListLacksIsRefused(): void
    {
        $model = $this->shownModel();
        $model['query_parameter_mappings']['ref'] = 'missing';

        try {
            $this->save()->form($this->website, $model, $this->shown());
            self::fail('A mapping must name a property.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('defined custom property', $e->getMessage());
        }
        self::assertSame([], $this->overrides()->own($this->website));
    }

    public function testEachSettingSaysWhereItsValueComesFrom(): void
    {
        $this->overrides()->change($this->website, ['page_sequence_enabled' => true], []);

        $sources = $this->describe()->model($this->website)['sources'] ?? [];

        self::assertSame('From Shop (group)', $sources['custom_data_properties']->text);
        self::assertSame('Set for this website', $sources['page_sequence_enabled']->text);
        self::assertSame('From All websites', $sources['query_parameter_persistence']->text);
        self::assertTrue($sources['page_sequence_enabled']->canReset());
    }

    public function testResetMakesASettingFollowTheGroupAgain(): void
    {
        $this->overrides()->change($this->website, ['query_parameter_persistence' => 'always'], []);

        $message = $this->reset()->modelForm($this->website, 'query_parameter_persistence');

        self::assertSame('Reset for Store: Query value persistence. It now follows Shop.', $message);
        self::assertSame([], $this->overrides()->own($this->website));
    }

    public function testResetIsRefusedWhenTheModelLeftWouldNotBeValid(): void
    {
        $own = ['plan' => self::PLAN, 'size' => [...self::PLAN, 'column' => 'size']];
        $this->overrides()->change($this->website, [
            'custom_data_properties' => $own,
            'query_parameter_mappings' => ['size' => 'size'],
        ], []);

        try {
            $this->reset()->modelForm($this->website, 'custom_data_properties');
            self::fail('The website\'s own mapping names a property only its own list has.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringStartsWith('Nothing was reset', $e->getMessage());
        }
        self::assertCount(2, $this->overrides()->own($this->website));

        $this->reset()->modelForm($this->website, ResetScopeSettings::ALL);
        self::assertSame([], $this->overrides()->own($this->website));
    }

    public function testPruneListsAndRemovesSettingsEqualToTheBroaderValue(): void
    {
        $this->overrides()->change($this->website, [
            'custom_data_properties' => ['plan' => self::PLAN],
            'query_parameter_persistence' => 'off',
            'page_sequence_enabled' => true,
        ], []);
        $prune = new PruneScopeSettings($this->overrides(), $this->tree(), $this->collection(), $this->model());

        $found = $prune->prune(true);

        self::assertCount(1, $found, 'The group\'s own settings differ from All websites.');
        self::assertSame(['website:'.$this->website->id(), 'Store'], [$found[0]['scope'], $found[0]['name']]);
        self::assertEqualsCanonicalizing(
            ['custom_data_properties', 'query_parameter_persistence'],
            $found[0]['keys'],
        );
        self::assertCount(3, $this->overrides()->own($this->website), '--check removes nothing.');

        $prune->prune(false);
        self::assertSame(['page_sequence_enabled' => true], $this->overrides()->own($this->website));
        self::assertSame([], $prune->prune(true));
    }

    /** @return array<string, mixed> the model the page showed, as its form posts it */
    private function shownModel(): array
    {
        return json_decode($this->shown(), true, flags: \JSON_THROW_ON_ERROR);
    }

    private function shown(): string
    {
        return $this->describe()->model($this->website)['shown'] ?? '';
    }

    private function save(): SaveScopeModel
    {
        return new SaveScopeModel($this->overrides(), $this->model(), $this->tree());
    }

    private function reset(): ResetScopeSettings
    {
        return new ResetScopeSettings($this->overrides(), $this->tree(), $this->model());
    }

    private function describe(): DescribeScopeSettings
    {
        return new DescribeScopeSettings($this->overrides(), $this->tree(), $this->collection(), $this->model());
    }

    private function collection(): CollectionScopeValues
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

    private function overrides(): CatalogScopeOverrides
    {
        return new CatalogScopeOverrides($this->catalog());
    }

    private function tree(): CatalogScopeTree
    {
        return new CatalogScopeTree($this->catalog(), new WebsiteConfigManager($this->projectDir));
    }

    private function catalog(): WebsiteScopeCatalog
    {
        return new WebsiteScopeCatalog($this->projectDir, 'test');
    }
}
