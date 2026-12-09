<?php

declare(strict_types=1);

namespace App\Integrations\WebsiteScope;

use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeOverrides;
use App\Entities\WebsiteScope\ScopeSettingKeys;
use App\Service\WebsiteScopeCatalog;

/**
 * Keeps scope settings in the website scope files, through WebsiteScopeCatalog:
 * `config/website-scopes/groups/<id>.yaml` and `.../websites/<script id>.yaml`.
 */
final class CatalogScopeOverrides implements ScopeOverrides
{
    public function __construct(private readonly WebsiteScopeCatalog $catalog)
    {
    }

    public function own(ScopeId $scope): array
    {
        $overlay = $this->catalog->readOverlay(self::folder($scope), $scope->id());
        if (!$overlay['ok']) {
            return [];
        }

        return array_filter(
            $overlay['values'],
            static fn (int|string $key): bool => ScopeSettingKeys::isScopeSetting((string) $key),
            ARRAY_FILTER_USE_KEY,
        );
    }

    public function change(ScopeId $scope, array $set, array $remove): void
    {
        $this->catalog->saveOverlay(self::folder($scope), $scope->id(), $set, $remove);
    }

    private static function folder(ScopeId $scope): string
    {
        return $scope->isGroup() ? 'groups' : 'websites';
    }
}
