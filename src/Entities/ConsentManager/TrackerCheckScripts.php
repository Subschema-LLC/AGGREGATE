<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The tracker check's own file, which the built-in banner loads only for a
 * tester (see ConsentTrackerCheck).
 */
interface TrackerCheckScripts
{
    /** The script, or null while the website's banner or its tracker check is off. */
    public function forWebsite(string $siteId, bool $compact): ?string;
}
