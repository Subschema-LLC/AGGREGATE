<?php

declare(strict_types=1);

namespace App\Service\Settings\Section;

use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\SettingSource;
use App\Features\WebsiteScope\DescribeScopeSettings\DescribeScopeSettings;
use App\Features\WebsiteScope\ResetScopeSettings\ResetScopeSettings;
use App\Features\WebsiteScope\SaveScopeModel\SaveScopeModel;
use App\Service\AggregateConfigLoader;
use App\Service\CustomDataSettings;
use App\Service\DataModelViews;
use App\Service\ScopeKeys;
use App\Service\Settings\AbstractSection;
use App\Service\Settings\SettingsWithScopeOverrides;
use App\Service\WebsiteScopeEditor;

/**
 * The data model, as the Data model page saves it: custom properties, query
 * parameter mappings, page depth and query persistence, checked as a whole.
 * Saving the deployment's model updates the reporting views as the page
 * does. With --scope a website or group gets its own value for each
 * setting named, checked with the settings it keeps following; the
 * reporting views follow its new columns only once they are published
 * (app:website-scopes publish-model). unset gives back the broader value of
 * each setting named, or of every setting.
 */
final class DataModelSection extends AbstractSection implements SettingsWithScopeOverrides
{
    public function __construct(
        private readonly AggregateConfigLoader $config,
        private readonly CustomDataSettings $settings,
        private readonly DataModelViews $views,
        private readonly WebsiteScopeEditor $scopes,
        private readonly SaveScopeModel $save,
        private readonly ResetScopeSettings $reset,
        private readonly DescribeScopeSettings $describe,
    ) {
    }

    public function name(): string
    {
        return 'data-model';
    }

    public function page(): string
    {
        return 'Collection > Data model';
    }

    public function target(): string
    {
        return self::TARGET_SCOPE;
    }

    public function keys(): array
    {
        return ScopeKeys::modelKeys();
    }

    public function values(?string $target = null): array
    {
        $selection = $this->selection($target);
        $config = $selection['kind'] === 'deployment' ? $this->config : $this->scopes->configFor($selection);

        return (new CustomDataSettings($config))->toArray();
    }

    public function environmentOverrides(?string $target = null): array
    {
        $this->selection($target);

        return [];
    }

    public function apply(array $changes, ?string $target = null, bool $check = false, bool $confirmed = false): array
    {
        $this->assertKnown($changes);
        $selection = $this->selection($target);
        if ($selection['kind'] !== 'deployment') {
            $saved = $this->save->model(ScopeId::fromValue($selection['value']), $changes, $check);

            return [self::done($check, $saved === []
                ? 'Nothing to save for '.$selection['label'].'.'
                : 'Saved for '.$selection['label'].': '.implode(', ', $saved).'. The other settings keep following the broader model. Reporting views still follow the deployment model until you publish new columns (app:website-scopes publish-model).')];
        }
        $model = [...$this->values($target), ...$changes];
        $this->settings->validate($model);
        if ($check) {
            return [self::done(true, '')];
        }
        $this->settings->save($model);

        return array_column($this->views->apply('Data model saved. Collection changes apply to future events.'), 1);
    }

    public function unset(array $keys, string $target, bool $check = false): string
    {
        $this->assertKnown(array_fill_keys($keys, null));
        $selection = $this->selection($target);
        if ($selection['kind'] === 'deployment') {
            throw new \InvalidArgumentException('Only a website or group has its own values to remove: name it with --scope.');
        }
        $removed = $this->reset->reset(ScopeId::fromValue($selection['value']), $keys, $check);

        return self::done($check, $removed === []
            ? 'Nothing to reset: '.$selection['label'].' already follows the broader setting for '.implode(', ', $keys).'.'
            : $selection['label'].' now follows the broader setting for '.implode(', ', $removed).'.');
    }

    public function sources(string $target): array
    {
        $selection = $this->selection($target);
        if ($selection['kind'] === 'deployment') {
            return [];
        }
        $sources = $this->describe->model(ScopeId::fromValue($selection['value']))['sources'] ?? [];

        return array_map(static fn (SettingSource $source): string => $source->text, $sources);
    }

    /** @return array{kind: string, id: ?string, value: string, label: string, overrides: list<string>, invalid: bool, error: ?string} */
    private function selection(?string $target): array
    {
        $selection = $this->scopes->selection($target ?? 'deployment', 'app_data_model');
        if ($selection['error'] !== null && $selection['kind'] === 'deployment' && $target !== null && $target !== 'deployment') {
            throw new \InvalidArgumentException('That scope is not available: use website:<script id>, group:<id> or deployment. '.$selection['error']);
        }

        return $selection;
    }

    protected function config(): AggregateConfigLoader
    {
        return $this->config;
    }
}
