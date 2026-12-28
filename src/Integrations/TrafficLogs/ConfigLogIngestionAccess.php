<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\LogIngestionAccess;
use App\Service\CollectionProfile;
use App\Service\FeatureFlags;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeResolver;

/**
 * Enforces the log_ingestion feature flag, a registered website, valid scope, tracking kill
 * switch, and strict-profile refusal for access-log imports.
 */
final class ConfigLogIngestionAccess implements LogIngestionAccess
{
    public const FEATURE_FLAG = 'log_ingestion';

    public function __construct(
        private readonly FeatureFlags $features,
        private readonly WebsiteScopeResolver $scopes,
        private readonly WebsiteConfigManager $websites,
    ) {
    }

    public function isFeatureEnabled(): bool
    {
        return $this->features->isEnabled(self::FEATURE_FLAG);
    }

    public function isRegistered(string $websiteToken): bool
    {
        return $this->websites->findOneByToken($websiteToken) !== null;
    }

    public function rejectionReason(string $websiteToken): ?string
    {
        if (!$this->isFeatureEnabled()) {
            return 'Log ingestion is disabled. Enable feature_flags.log_ingestion.enabled in YAML.';
        }

        if (!$this->isRegistered($websiteToken)) {
            return 'No registered website has this token; refusing log import.';
        }

        $scoped = $this->scopes->forToken($websiteToken);
        if ($scoped->isScopeInvalid()) {
            return 'The website configuration is invalid; refusing log import.';
        }

        if ((new CollectionProfile($scoped))->isStrict()) {
            return 'Log ingestion is refused for websites using the strict collection profile.';
        }

        if (!$scoped->getBoolWithEnvFallback('anonymous_tracking_enabled', true)) {
            return 'Analytics collection is disabled for this website.';
        }

        return null;
    }
}
