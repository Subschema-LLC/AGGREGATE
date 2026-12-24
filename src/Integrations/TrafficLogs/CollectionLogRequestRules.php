<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\LogRequestRules;
use App\Service\PrivacyPolicy;
use App\Service\PrivacySanitizer;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteDomainPolicy;
use App\Service\WebsiteScopeResolver;

/** The collection endpoint's own domain policy, path sanitizer and excluded paths. */
final class CollectionLogRequestRules implements LogRequestRules
{
    public function __construct(
        private readonly PrivacySanitizer $sanitizer,
        private readonly WebsiteScopeResolver $scopes,
        private readonly WebsiteConfigManager $websites,
        private readonly WebsiteDomainPolicy $domains = new WebsiteDomainPolicy(),
    ) {
    }

    public function acceptsHost(string $websiteToken, string $host): bool
    {
        $website = $this->websites->findOneByToken($websiteToken);

        return $website !== null && $this->domains->allows($website, 'https://'.$host);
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
