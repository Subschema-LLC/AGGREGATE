<?php

declare(strict_types=1);

namespace App\Integrations\Releases;

use App\Entities\Release\LatestRelease;
use App\Entities\Release\ReleaseAssetUrl;
use App\Service\ReleaseMetadata;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Reads the latest release through github.com's public download links. These
 * are not GitHub API calls, so they do not count against the API's hourly limit
 * of 60 requests for an installation without AGGREGATE_GITHUB_TOKEN. Three
 * requests: the latest-release link, its tagged manifest link and the asset
 * storage GitHub redirects that to. Every redirect is checked before it is
 * followed; nothing is downloaded from anywhere else.
 */
final class GitHubLatestRelease implements LatestRelease
{
    private const MANIFEST = 'aggregate-release.json';
    private const SECONDS = 20;
    private const REDIRECTS = [301, 302, 303, 307, 308];
    private const BAD_REDIRECT = 'GitHub returned an unexpected release redirect.';
    private const INCOMPLETE =
        'GitHub could not complete the packaged-release check. Try again later.';
    private const RATE_LIMITED =
        'GitHub denied or rate-limited the release check. Try again later.';
    private const TOO_LARGE = 'GitHub release metadata exceeds the permitted response size.';
    private const TIMED_OUT =
        'The packaged-release check exceeded its time limit. Try again later.';
    private const UNREADABLE =
        'GitHub release metadata could not be read. Check network access and try again later.';

    public function __construct(private readonly HttpClientInterface $httpClient)
    {
    }

    public function read(string $repository, string $repositoryUrl): ?array
    {
        $deadline = microtime(true) + self::SECONDS;
        $latest = $this->get($repositoryUrl.'/releases/latest/download/'.self::MANIFEST, $deadline);
        $status = $this->status($latest);
        if ($status === 404) {
            // No release is marked latest, or it has no package manifest.
            $latest->cancel();

            return null;
        }
        $tagged = $this->redirect($latest, $status);
        $prefix = $repositoryUrl.'/releases/download/v';
        $suffix = '/'.self::MANIFEST;
        $version = substr($tagged, strlen($prefix), -strlen($suffix));
        if (strncasecmp($tagged, $prefix, strlen($prefix)) !== 0 || !str_ends_with($tagged, $suffix)
            || !ReleaseMetadata::isVersion($version)) {
            throw new \RuntimeException(self::BAD_REDIRECT);
        }
        $manifest = $this->get($tagged, $deadline);
        $storage = $this->redirect($manifest, $this->status($manifest));
        if (!ReleaseAssetUrl::isCdnRedirect($storage)) {
            throw new \RuntimeException(self::BAD_REDIRECT);
        }
        $json = $this->body($this->get($storage, $deadline), $deadline);
        try {
            $metadata = ReleaseMetadata::parse($json, true, $repository);
        } catch (\InvalidArgumentException $e) {
            $reason = 'The latest package manifest is invalid: '.$e->getMessage();
            throw new \RuntimeException($reason, previous: $e);
        }
        if ($metadata['version'] !== $version) {
            throw new \RuntimeException('The latest manifest does not match its release version.');
        }

        return $this->candidate($repositoryUrl, $version, $metadata);
    }

    /**
     * @param array<string, mixed> $metadata
     *
     * @return array<string, mixed>
     */
    private function candidate(string $repositoryUrl, string $version, array $metadata): array
    {
        $base = $repositoryUrl.'/releases/download/v'.$version.'/';
        $links = [
            'package' => $base.'aggregate-'.$version.'.zip',
            'manifest' => $base.self::MANIFEST,
            'signature' => $base.self::MANIFEST.'.sig',
        ];
        $candidate = [
            'version' => $version,
            'release_url' => $repositoryUrl.'/releases/tag/v'.$version,
            'package_size' => $metadata['package']['size'],
            'metadata' => $metadata,
        ];
        foreach ($links as $name => $url) {
            // People and the installer use the same public link.
            $candidate[$name.'_url'] = $url;
            $candidate[$name.'_fetch_url'] = $url;
        }

        return $candidate;
    }

    private function get(string $url, float $deadline): ResponseInterface
    {
        $remaining = $this->remaining($deadline);
        try {
            return $this->httpClient->request('GET', $url, [
                'headers' => [
                    'Accept' => 'application/octet-stream',
                    'User-Agent' => 'Aggregate-Release-Checker',
                ],
                'timeout' => min(5, $remaining), 'max_duration' => min(10, $remaining),
                'max_redirects' => 0, 'buffer' => false,
            ]);
        } catch (ExceptionInterface $e) {
            throw $this->unreadable($e);
        }
    }

    private function status(ResponseInterface $response): int
    {
        try {
            return $response->getStatusCode();
        } catch (ExceptionInterface $e) {
            $response->cancel();
            throw $this->unreadable($e);
        }
    }

    private function redirect(ResponseInterface $response, int $status): string
    {
        try {
            $locations = $response->getHeaders(false)['location'] ?? [];
        } catch (ExceptionInterface $e) {
            throw $this->unreadable($e);
        } finally {
            $response->cancel();
        }
        if ($status === 403 || $status === 429) {
            throw new \RuntimeException(self::RATE_LIMITED);
        }
        if (!in_array($status, self::REDIRECTS, true)) {
            throw new \RuntimeException(self::INCOMPLETE);
        }
        if (count($locations) !== 1) {
            throw new \RuntimeException(self::BAD_REDIRECT);
        }

        return $locations[0];
    }

    private function body(ResponseInterface $response, float $deadline): string
    {
        $body = '';
        try {
            if ($response->getStatusCode() !== 200) {
                throw new \RuntimeException(self::INCOMPLETE);
            }
            foreach ($this->httpClient->stream($response, $this->remaining($deadline)) as $chunk) {
                if ($chunk->isTimeout()) {
                    throw new \RuntimeException(self::TIMED_OUT);
                }
                $body .= $chunk->getContent();
                if (strlen($body) > ReleaseMetadata::MAX_BYTES) {
                    throw new \RuntimeException(self::TOO_LARGE);
                }
                $this->remaining($deadline);
            }
        } catch (ExceptionInterface $e) {
            throw $this->unreadable($e);
        } finally {
            $response->cancel();
        }

        return $body;
    }

    private function remaining(float $deadline): float
    {
        $remaining = $deadline - microtime(true);
        if ($remaining <= 0) {
            throw new \RuntimeException(self::TIMED_OUT);
        }

        return $remaining;
    }

    private function unreadable(ExceptionInterface $e): \RuntimeException
    {
        return new \RuntimeException(self::UNREADABLE, previous: $e);
    }
}
