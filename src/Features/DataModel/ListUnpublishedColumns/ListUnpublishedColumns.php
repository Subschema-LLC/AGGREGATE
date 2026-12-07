<?php

declare(strict_types=1);

namespace App\Features\DataModel\ListUnpublishedColumns;

use App\Entities\DataModel\ScopeModels;

/**
 * Lists the reporting columns that website and group models define for
 * properties the deployment model does not have. The private reporting views
 * are built from the deployment model only, so these columns stay out of the
 * views until they are published, which copies exactly these properties.
 */
final class ListUnpublishedColumns
{
    /** The fields of a property definition that name a reporting column. */
    private const COLUMN_FIELDS = ['column', 'numeric_column'];

    public function __construct(private readonly ScopeModels $models)
    {
    }

    /**
     * @return list<array{property: string, columns: list<string>, scopes: list<string>}>
     */
    public function list(): array
    {
        $deployment = $this->models->deploymentProperties();
        $rows = [];
        foreach ($this->models->scopeProperties() as $scope) {
            foreach ($scope['properties'] as $key => $definition) {
                $columns = self::columns($definition);
                if (isset($deployment[$key]) || $columns === []) {
                    continue;
                }
                $row = $rows[$key] ?? ['property' => $key, 'columns' => [], 'scopes' => []];
                $row['columns'] = array_values(array_unique([...$row['columns'], ...$columns]));
                $row['scopes'][] = $scope['label'];
                $rows[$key] = $row;
            }
        }
        ksort($rows, SORT_STRING);

        return array_values($rows);
    }

    /**
     * @param array<string, mixed> $definition
     *
     * @return list<string>
     */
    private static function columns(array $definition): array
    {
        $columns = [];
        foreach (self::COLUMN_FIELDS as $field) {
            $column = $definition[$field] ?? null;
            if (is_string($column) && $column !== '') {
                $columns[] = $column;
            }
        }

        return $columns;
    }
}
