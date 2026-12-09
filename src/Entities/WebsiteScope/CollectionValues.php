<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * Collection controls' values as the page reads and posts them, in one form
 * that can be compared: the same setting gives the same value whether it was
 * read from the YAML layers or posted by the page.
 */
interface CollectionValues
{
    /**
     * The values in effect for a website or group, or for All websites when
     * null, environment variables included. A value that is saved but not
     * valid is null, so any value the page posts for it counts as a change.
     *
     * @return array<string, mixed> by setting key
     */
    public function effective(?ScopeId $scope): array;

    /**
     * The values the website or group would have without its own: those of
     * its group, or of All websites.
     *
     * @return array<string, mixed> by setting key
     */
    public function inherited(ScopeId $scope): array;

    /**
     * Values from the page's form fields. Throws \InvalidArgumentException,
     * with a message the page can show, for a value the page would refuse.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed> by setting key
     */
    public function fromForm(array $fields): array;

    /**
     * The page's form fields for these values, as the page would post them.
     *
     * @param array<string, mixed> $values
     *
     * @return array<string, string>
     */
    public function toForm(array $values): array;

    /**
     * The settings an environment variable sets, which no scope can change.
     *
     * @return list<string>
     */
    public function locked(): array;
}
