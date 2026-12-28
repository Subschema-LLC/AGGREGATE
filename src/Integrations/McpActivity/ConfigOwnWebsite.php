<?php

declare(strict_types=1);

namespace App\Integrations\McpActivity;

use App\Entities\McpActivity\OwnWebsite;
use App\Service\ReportingApi\ReportingApiSettings;
use App\Service\WebsiteConfigManager;

/** The mcp_own_activity_website setting, and the websites in config/websites.yaml. */
final class ConfigOwnWebsite implements OwnWebsite
{
    public function __construct(
        private readonly ReportingApiSettings $settings,
        private readonly WebsiteConfigManager $websites,
    ) {
    }

    public function token(): ?string
    {
        try {
            $token = $this->settings->toArray()[ReportingApiSettings::OWN_ACTIVITY_WEBSITE];
        } catch (\RuntimeException|\InvalidArgumentException) {
            return null;
        }

        return $token === '' ? null : $token;
    }

    public function choices(): array
    {
        return array_column($this->websites->sites(), 'name', 'token');
    }
}
