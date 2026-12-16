<?php

declare(strict_types=1);

namespace App\Entities\Release;

/**
 * The release a repository marks as its latest, read through public download
 * links rather than the GitHub API, so installations without a token do not
 * use up the API's hourly limit.
 */
interface LatestRelease
{
    /**
     * The latest packaged release with its parsed, unverified manifest, or null
     * when the latest release has no package manifest. The array holds version,
     * release_url, package_url, manifest_url and signature_url (the links shown
     * to people), package_fetch_url, manifest_fetch_url and signature_fetch_url
     * (the links downloaded), package_size and metadata.
     *
     * @return ?array<string, mixed>
     *
     * @throws \RuntimeException when the release cannot be read or looks wrong
     */
    public function read(string $repository, string $repositoryUrl): ?array;
}
