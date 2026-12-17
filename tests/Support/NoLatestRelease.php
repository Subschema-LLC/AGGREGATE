<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entities\Release\LatestRelease;

/** No release is marked latest, so the updater searches the GitHub API. */
final class NoLatestRelease implements LatestRelease
{
    public function read(string $repository, string $repositoryUrl): ?array
    {
        return null;
    }
}
