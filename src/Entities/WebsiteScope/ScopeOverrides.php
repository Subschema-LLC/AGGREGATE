<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * Where each website's and group's own settings are kept.
 */
interface ScopeOverrides
{
    /**
     * The settings this scope sets itself, by key. A scope that sets nothing,
     * or whose file cannot be read, has none.
     *
     * @return array<string, mixed>
     */
    public function own(ScopeId $scope): array;

    /**
     * Sets and removes this scope's own settings in one write. A key it does
     * not name keeps its current value. Throws \InvalidArgumentException, and
     * writes nothing, when the result would not be a valid setting file.
     *
     * @param array<string, mixed> $set
     * @param list<string> $remove
     */
    public function change(ScopeId $scope, array $set, array $remove): void;
}
