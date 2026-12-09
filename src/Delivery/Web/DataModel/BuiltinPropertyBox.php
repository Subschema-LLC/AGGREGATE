<?php

declare(strict_types=1);

namespace App\Delivery\Web\DataModel;

use App\Service\CustomDataSettings as Model;

/**
 * The Data model page's box of built-in properties, such as page depth: the
 * rows it shows, and the property definitions a submitted box sets.
 */
final class BuiltinPropertyBox
{
    private const LABELS = [
        Model::PAGE_SEQUENCE_PROPERTY => 'Page depth',
        Model::ENTRY_CHANNEL_PROPERTY => 'Entry channel',
        Model::WEBSITE_GROUP_PROPERTY => 'Website group',
    ];

    private const HELP = [
        Model::PAGE_SEQUENCE_PROPERTY => '1 for the first tracked page in a browser tab, then 2, 3 '
            .'and so on; 20 means 20 or more. Recorded while page depth is on.',
        Model::ENTRY_CHANNEL_PROPERTY => 'How the visitor arrived in the browser tab: direct, '
            .'search, social, email, referral or internal, kept for the pages that follow. '
            .'Recorded while values are kept for the tab session.',
        Model::WEBSITE_GROUP_PROPERTY => 'The display name of the website’s group from Website '
            .'groups, or (ungrouped) when the website is not in a group. Added to both the '
            .'approved bi_anonymous_* views and the private reporting views for roll-up reporting.',
    ];

    private const ORGANIZATION_HELP = 'true when the browser carries your team’s marker, false '
        .'otherwise. Recorded on every event, so reports can leave out your own visits.';

    private const INVALID = 'Invalid built-in property settings. Nothing was saved.';

    /**
     * Whether each built-in property has a reporting column, and its name. A
     * failed save shows what was submitted.
     *
     * @param array<string, mixed> $model
     * @param array<string, mixed>|null $submitted
     *
     * @return list<array{key: string, label: string, help: string, kind: string,
     *   included: bool, column: string, text_column: string}>
     */
    public static function rows(array $model, ?array $submitted): array
    {
        $items = [];
        foreach (Model::BUILTIN_PROPERTIES as $key => $builtin) {
            $saved = $model[Model::PROPERTIES_KEY][$key] ?? null;
            $column = (string) ($saved[$builtin['alias']] ?? '');
            $included = $column !== '';
            $row = $submitted[$key] ?? null;
            if (is_array($row)) {
                $included = ($row['include'] ?? '0') === '1';
                $column = is_string($row['column'] ?? null) ? trim($row['column']) : $column;
            }
            $numeric = $builtin['alias'] === 'numeric_column';
            $items[] = [
                'key' => $key,
                'label' => self::LABELS[$key] ?? 'Organization traffic',
                'help' => self::HELP[$key] ?? self::ORGANIZATION_HELP,
                'kind' => $numeric ? 'number' : 'text',
                'included' => $included,
                'column' => $column !== '' ? $column : $key,
                // An earlier text alias of page_sequence stays as it is.
                'text_column' => $numeric ? (string) ($saved['column'] ?? '') : '',
            ];
        }

        return $items;
    }

    /**
     * Adds the box to the submitted rows. A ticked box sets that property's
     * reporting column; an unticked one clears it. Other fields of a saved
     * definition, such as an earlier text alias of page_sequence, stay. Forms
     * without the box keep the saved definitions.
     *
     * @param array<string, array<string, mixed>> $properties
     * @param array<string, array<string, mixed>> $saved the model's saved definitions
     *
     * @return array<string, array<string, mixed>>
     */
    public static function fromForm(array $properties, mixed $builtins, array $saved): array
    {
        $known = array_keys(Model::BUILTIN_PROPERTIES);
        if ($builtins !== null
            && (!is_array($builtins) || array_diff(array_keys($builtins), $known) !== [])) {
            throw new \InvalidArgumentException(self::INVALID);
        }
        foreach (Model::BUILTIN_PROPERTIES as $key => $builtin) {
            $row = $builtins[$key] ?? null;
            if ($row === null) {
                // An older form, or an API client, lists them as ordinary rows.
                if (!isset($properties[$key]) && isset($saved[$key])) {
                    $properties[$key] = $saved[$key];
                }
                continue;
            }
            if (isset($properties[$key])) {
                throw new \InvalidArgumentException($key.' is built in: choose its reporting '
                    .'column under Built-in properties instead of adding it as a property. '
                    .'Nothing was saved.');
            }
            if (!is_array($row) || array_diff(array_keys($row), ['include', 'column']) !== []
                || !in_array($row['include'] ?? '0', ['0', '1'], true)
                || !is_string($row['column'] ?? '')) {
                throw new \InvalidArgumentException(self::INVALID);
            }
            $alias = $builtin['alias'];
            $column = trim((string) ($row['column'] ?? ''));
            if (($row['include'] ?? '0') === '1') {
                $definition = $saved[$key] ?? Model::builtinDefinition($key, '');
                $properties[$key] = [...$definition, $alias => $column !== '' ? $column : $key];
            } elseif (isset($saved[$key])) {
                $properties[$key] = $saved[$key];
                unset($properties[$key][$alias]);
                if ($alias === 'column') {
                    $properties[$key]['column'] = '';
                }
            }
        }

        return $properties;
    }
}
