<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * The data model's settings for a website, a group or All websites, checked
 * and normalized together, since its settings depend on each other: a query
 * mapping names a property, and page depth needs its built-in property.
 */
interface ModelValues
{
    /**
     * The model in effect for a website or group, or for All websites when
     * null; null when its YAML cannot be read as a valid model.
     *
     * @return array<string, mixed>|null by setting key
     */
    public function effective(?ScopeId $scope): ?array;

    /**
     * The model the website or group would have without its own settings.
     *
     * @return array<string, mixed>|null by setting key
     */
    public function inherited(ScopeId $scope): ?array;

    /**
     * A whole model, checked and normalized. Throws \InvalidArgumentException,
     * with a message the page can show, for a model the page would refuse.
     *
     * @param array<string, mixed> $model
     *
     * @return array<string, mixed>
     */
    public function check(array $model): array;

    /**
     * The settings an environment variable sets, which no scope can change.
     *
     * @return list<string>
     */
    public function locked(): array;
}
