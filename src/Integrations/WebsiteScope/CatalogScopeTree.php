<?php

declare(strict_types=1);

namespace App\Integrations\WebsiteScope;

use App\Entities\WebsiteScope\ScopeId;
use App\Entities\WebsiteScope\ScopeTree;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeCatalog;

/**
 * Websites and groups as config/websites.yaml and config/website-scopes.yaml
 * list them. A website whose token another website shares has no settings of
 * its own, so it is never a group's member here.
 */
final class CatalogScopeTree implements ScopeTree
{
    public function __construct(
        private readonly WebsiteScopeCatalog $catalog,
        private readonly WebsiteConfigManager $websites,
    ) {
    }

    public function parentOf(ScopeId $scope): ?ScopeId
    {
        if ($scope->isGroup()) {
            return null;
        }
        $token = $this->websites->findOneById($scope->id())['token'] ?? null;
        $group = is_string($token) ? $this->catalog->groupIdForToken($token) : null;

        return $group === null ? null : ScopeId::group($group);
    }

    public function name(ScopeId $scope): string
    {
        $name = $scope->isGroup()
            ? $this->catalog->groupName($scope->id())
            : ($this->websites->findOneById($scope->id())['name'] ?? null);

        return is_string($name) && $name !== '' ? $name : $scope->value();
    }

    public function groupWord(): string
    {
        return mb_strtolower($this->catalog->label()['singular']);
    }

    public function websitesIn(ScopeId $group): array
    {
        if (!$group->isGroup()) {
            return [];
        }
        $members = [];
        foreach ($this->websites->sites() as $site) {
            if ($this->websites->findOneById($site['id']) === null) {
                continue;
            }
            if ($this->catalog->groupIdForToken($site['token']) === $group->id()) {
                $members[] = ScopeId::website($site['id']);
            }
        }

        return $members;
    }

    public function withSettings(): array
    {
        $scopes = [];
        foreach ($this->catalog->overlayDocuments() as $document) {
            if ($document['kind'] === 'group') {
                $scopes[] = ScopeId::group($document['id']);
            } elseif ($this->websites->findOneById($document['id']) !== null) {
                $scopes[] = ScopeId::website($document['id']);
            }
        }

        return $scopes;
    }
}
