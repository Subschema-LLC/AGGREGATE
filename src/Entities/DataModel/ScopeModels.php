<?php

declare(strict_types=1);

namespace App\Entities\DataModel;

/**
 * Where the data models are kept: the deployment model, which the private
 * reporting views are built from, and the website and group models that
 * replace it for collection on their own websites.
 */
interface ScopeModels
{
    /**
     * The deployment model's properties, keyed by JSON key.
     *
     * @return array<string, array<string, mixed>>
     */
    public function deploymentProperties(): array;

    /**
     * Each readable website or group model that sets its own properties, under
     * the name the dashboard shows for it. A file that cannot be read is left
     * out here; publishing refuses it with its own message.
     *
     * @return list<array{label: string, properties: array<string, array<string, mixed>>}>
     */
    public function scopeProperties(): array;
}
