<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/** Contract for whether a website may have MCP activity stored. */
interface ActivityAccess
{
    /** Whether the installation-wide mcp_activity feature flag is on. */
    public function isFeatureEnabled(): bool;

    /** Whether exactly one registered website has this token. */
    public function isRegistered(string $websiteToken): bool;

    /**
     * Null when activity may be stored, or a short reason why not: the feature is
     * off, the website is unknown or misconfigured, uses the strict collection
     * profile, or has collection turned off.
     */
    public function rejectionReason(string $websiteToken): ?string;
}
