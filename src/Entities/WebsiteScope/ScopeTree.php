<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * How websites and groups nest: All websites, then a website's group, then the
 * website. A group has no parent scope; neither has a website outside a group.
 */
interface ScopeTree
{
    /** The group a website belongs to, or null when the next layer is All websites. */
    public function parentOf(ScopeId $scope): ?ScopeId;

    /** The website's or group's name, as the website selector shows it. */
    public function name(ScopeId $scope): string;

    /** The word this installation uses for a group, in lower case for a sentence: group, brand. */
    public function groupWord(): string;

    /**
     * The websites in a group that can have settings of their own.
     *
     * @return list<ScopeId>
     */
    public function websitesIn(ScopeId $group): array;

    /**
     * Every group, then every website that has a settings file of its own.
     *
     * @return list<ScopeId>
     */
    public function withSettings(): array;
}
