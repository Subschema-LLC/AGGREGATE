<?php

declare(strict_types=1);

namespace App\Tests\Features\DataModel\ListUnpublishedColumns;

use App\Entities\DataModel\ScopeModels;
use App\Features\DataModel\ListUnpublishedColumns\ListUnpublishedColumns;
use PHPUnit\Framework\TestCase;

final class ListUnpublishedColumnsTest extends TestCase
{
    public function testAScopeColumnMissingFromTheDeploymentModelIsListedWithItsScope(): void
    {
        $rows = $this->list(
            ['plan' => ['column' => 'plan']],
            [['label' => 'Shop', 'properties' => [
                'plan' => ['column' => 'plan'],
                'event_metadata' => ['column' => 'event_metadata', 'description' => 'Extra detail'],
            ]]],
        );

        self::assertSame([
            ['property' => 'event_metadata', 'columns' => ['event_metadata'], 'scopes' => ['Shop']],
        ], $rows);
    }

    public function testAPropertyWithoutAReportingColumnIsNotListed(): void
    {
        $rows = $this->list([], [['label' => 'Shop', 'properties' => [
            'collected_only' => ['column' => '', 'description' => ''],
        ]]]);

        self::assertSame([], $rows);
    }

    public function testScopesThatShareAPropertyAreListedOnOneRowWithEachColumn(): void
    {
        $rows = $this->list([], [
            ['label' => 'Brands', 'properties' => ['price' => ['column' => 'price']]],
            ['label' => 'Shop', 'properties' => [
                'price' => ['column' => 'price', 'numeric_column' => 'price_value'],
                'basket' => ['column' => '', 'numeric_column' => 'basket_size'],
            ]],
        ]);

        self::assertSame([
            ['property' => 'basket', 'columns' => ['basket_size'], 'scopes' => ['Shop']],
            ['property' => 'price', 'columns' => ['price', 'price_value'], 'scopes' => ['Brands', 'Shop']],
        ], $rows);
    }

    /**
     * @param array<string, array<string, mixed>> $deployment
     * @param list<array{label: string, properties: array<string, array<string, mixed>>}> $scopes
     *
     * @return list<array{property: string, columns: list<string>, scopes: list<string>}>
     */
    private function list(array $deployment, array $scopes): array
    {
        $models = new class ($deployment, $scopes) implements ScopeModels {
            public function __construct(private readonly array $deployment, private readonly array $scopes)
            {
            }

            public function deploymentProperties(): array
            {
                return $this->deployment;
            }

            public function scopeProperties(): array
            {
                return $this->scopes;
            }
        };

        return (new ListUnpublishedColumns($models))->list();
    }
}
