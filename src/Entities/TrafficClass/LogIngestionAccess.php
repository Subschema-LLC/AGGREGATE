<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * Checks whether automated access-log ingestion is permitted for a website.
 */
interface LogIngestionAccess
{
    /**
     * Returns whether the installation-wide log_ingestion feature flag is on.
     */
    public function isFeatureEnabled(): bool;

    /** Whether exactly one registered website has this token. */
    public function isRegistered(string $websiteToken): bool;

    /**
     * Returns null when log ingestion is allowed, or a concise reason why it
     * is refused (feature flag off, unknown website, invalid scope, strict profile, or tracking
     * disabled).
     */
    public function rejectionReason(string $websiteToken): ?string;
}
