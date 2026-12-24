<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * The path rules the collection endpoint applies, for access-log lines: an
 * imported request must not keep more of its path than a tracked one.
 */
interface LogPathRules
{
    /**
     * The path as the collection endpoint would store it, with identifiers
     * redacted, or null when it cannot be used.
     */
    public function sanitize(string $path): ?string;

    /**
     * Whether the website's anonymous_excluded_paths cover a sanitized path.
     * True too when the website's settings cannot be trusted.
     */
    public function isExcluded(string $websiteToken, string $sanitizedPath): bool;
}
