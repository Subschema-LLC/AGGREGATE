<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\LogPathRules;
use App\Service\PrivacyPolicy;
use App\Service\PrivacySanitizer;
use App\Service\WebsiteScopeResolver;

/** The collection endpoint's own path sanitizer and excluded paths, for access-log lines. */
final class CollectionLogPathRules implements LogPathRules
{
    public function __construct(
        private readonly PrivacySanitizer $sanitizer,
        private readonly WebsiteScopeResolver $scopes,
    ) {
    }

    public function sanitize(string $path): ?string
    {
        // A log can hold raw bytes that a browser's JSON never could.
        return preg_match('//u', $path) === 1
            ? $this->sanitizer->sanitizePagePath($path)
            : null;
    }

    public function isExcluded(string $websiteToken, string $sanitizedPath): bool
    {
        $settings = $this->scopes->forToken($websiteToken);

        return $settings->isScopeInvalid()
            || $settings->hasLoadError()
            || (new PrivacyPolicy($settings))->isExcludedPath($sanitizedPath);
    }
}
