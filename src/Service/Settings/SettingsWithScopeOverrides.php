<?php

declare(strict_types=1);

namespace App\Service\Settings;

/**
 * A section a website or group can override, whose own values can also be
 * removed again so it follows the broader setting (app:config unset).
 */
interface SettingsWithScopeOverrides
{
    /**
     * Removes the website's or group's own values for these keys, so they
     * follow the broader setting again.
     *
     * @param list<string> $keys
     *
     * @return string what happened
     */
    public function unset(array $keys, string $target, bool $check = false): string;

    /**
     * Where each setting's value comes from for a website or group, as the
     * page shows it beside the field: empty for the deployment, or for a
     * section that does not say yet.
     *
     * @return array<string, string> by setting key
     */
    public function sources(string $target): array;
}
