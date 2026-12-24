<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Decides whether a parsed access log line counts as a page or document
 * request, and strips query strings and fragments. The path it returns is the
 * logged one: LogRequestRules sanitizes it before it is counted or stored.
 *
 * Images, styles, scripts, fonts, media, robots.txt and sitemaps are dropped.
 * JSON, Markdown and llms.txt are kept because AI agents and fetchers read them.
 */
final class LogRequestFilter
{
    private const IGNORED_EXTENSIONS = [
        'css', 'js', 'mjs', 'cjs', 'map',
        'png', 'jpg', 'jpeg', 'gif', 'webp', 'avif', 'svg', 'ico', 'bmp', 'tiff',
        'woff', 'woff2', 'ttf', 'otf', 'eot',
        'mp3', 'mp4', 'webm', 'ogg', 'wav', 'mov',
    ];

    private const IGNORED_PATHS = [
        '/robots.txt',
        '/sitemap.xml',
        '/sitemap_index.xml',
        '/favicon.ico',
    ];

    /**
     * Returns the query-free normalized path when the request should be
     * measured, or null when it should be skipped.
     */
    public static function pagePath(ParsedLogLine $line): ?string
    {
        if (strcasecmp($line->method, 'GET') !== 0) {
            return null;
        }
        if ($line->status < 200 || $line->status >= 300) {
            return null;
        }
        $path = self::stripQueryAndFragment($line->target);
        $lower = strtolower($path);
        if (in_array($lower, self::IGNORED_PATHS, true)) {
            return null;
        }
        if (str_ends_with($lower, '-sitemap.xml') || str_contains($lower, '/sitemap-')) {
            return null;
        }
        $extension = pathinfo($lower, PATHINFO_EXTENSION);
        if ($extension !== '' && in_array($extension, self::IGNORED_EXTENSIONS, true)) {
            return null;
        }

        return $path;
    }

    private static function stripQueryAndFragment(string $target): string
    {
        // A proxy logs the absolute form; only its path belongs to the website.
        $path = preg_replace('#^https?://[^/?\#]*#i', '', $target) ?? '';
        $queryPos = strpos($path, '?');
        if ($queryPos !== false) {
            $path = substr($path, 0, $queryPos);
        }
        $hashPos = strpos($path, '#');
        if ($hashPos !== false) {
            $path = substr($path, 0, $hashPos);
        }
        // One leading slash: "//name" would read as a host, not a path.
        return '/'.ltrim($path, '/');
    }
}
