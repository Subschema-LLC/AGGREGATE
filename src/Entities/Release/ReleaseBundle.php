<?php

declare(strict_types=1);

namespace App\Entities\Release;

/**
 * The update bundle on each release (aggregate-update-VERSION.zip): one ZIP
 * holding the release ZIP, aggregate-release.json and its .sig, so a manual
 * update needs one download. The bundle is never trusted itself; the three
 * files it carries are verified exactly as when they are uploaded apart.
 */
interface ReleaseBundle
{
    /** Whether the ZIP at this path is an update bundle, not a release ZIP. */
    public function isBundle(string $path): bool;

    /**
     * Copy the bundle's three files into a new folder inside $parent, under
     * the names an upload gets, without verifying them.
     *
     * @return array{package: string, manifest: string, signature: string}
     *
     * @throws \RuntimeException when the file is not a well-formed bundle
     */
    public function unpack(string $bundle, string $parent): array;
}
