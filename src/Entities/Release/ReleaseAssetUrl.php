<?php

declare(strict_types=1);

namespace App\Entities\Release;

/** Where GitHub may send a release download: its own asset storage, nowhere else. */
final class ReleaseAssetUrl
{
    private const PATH = '~^/github-production-release-asset(?:-[a-z0-9]+)?/~D';
    private const HOSTS = ['release-assets.githubusercontent.com', 'objects.githubusercontent.com'];

    public static function isCdnRedirect(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && ($parts['scheme'] ?? null) === 'https'
            && in_array($parts['host'] ?? null, self::HOSTS, true)
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['fragment'])
            && (!isset($parts['port']) || $parts['port'] === 443)
            && preg_match(self::PATH, $parts['path'] ?? '') === 1;
    }
}
