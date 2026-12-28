<?php

declare(strict_types=1);

namespace App\Integrations\McpActivity;

use App\Entities\McpActivity\ActivityAccess;
use App\Service\CollectionProfile;
use App\Service\FeatureFlags;
use App\Service\WebsiteConfigManager;
use App\Service\WebsiteScopeResolver;

/**
 * Whether MCP activity may be stored, from the mcp_activity feature flag and the
 * website's own settings. The rules are the ones access logs follow.
 */
final class ConfigActivityAccess implements ActivityAccess
{
    public const FEATURE_FLAG = 'mcp_activity';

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
            return 'MCP activity is off. Turn on feature_flags.mcp_activity.enabled in YAML.';
        }
        if (!$this->isRegistered($websiteToken)) {
            return 'No registered website has this token.';
        }
        $settings = $this->scopes->forToken($websiteToken);
        if ($settings->isScopeInvalid()) {
            return 'The website configuration is invalid.';
        }
        if ((new CollectionProfile($settings))->isStrict()) {
            return 'Websites using the strict collection profile do not store MCP activity.';
        }

        return $settings->getBoolWithEnvFallback('anonymous_tracking_enabled', true)
            ? null
            : 'Analytics collection is turned off for this website.';
    }
}
