<?php

declare(strict_types=1);

namespace App\Integrations\ConsentManager;

use App\Entities\ConsentManager\TrackerCheckScripts;
use App\Service\BrowserScriptCompactor;
use App\Service\SiteScriptConfig;

/**
 * Reads the tracker check from CHECK by Subschema's drop-in folder, so both
 * banners run the same check with the same vendor rules.
 */
final class DropInTrackerCheckScripts implements TrackerCheckScripts
{
    public function __construct(
        private readonly SiteScriptConfig $sites,
        private readonly BrowserScriptCompactor $compactor,
        private readonly string $projectDir,
    ) {
    }

    public function forWebsite(string $siteId, bool $compact): ?string
    {
        $consent = $this->sites->consent($siteId);
        if (!$consent['enabled'] || !isset($consent['tracker_check']['value'])) {
            return null;
        }
        $path = $this->projectDir.'/micro-consent-dropins/js/tracker-check.js';
        $source = @file_get_contents($path);
        if (!is_string($source) || trim($source) === '') {
            throw new \RuntimeException('The tracker check script is unavailable.');
        }

        return ($compact ? $this->compactor->compact($source) : null) ?? $source;
    }
}
