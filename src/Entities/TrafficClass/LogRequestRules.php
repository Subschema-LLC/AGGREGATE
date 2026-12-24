<?php

declare(strict_types=1);

namespace App\Entities\TrafficClass;

/**
 * The rules the collection endpoint applies to a request, for access-log lines:
 * an imported request must come from the website's own hosts, and must not keep
 * more of its path than a tracked one.
 */
interface LogRequestRules
{
    /** Whether the website's domain policy allows this logged host. */
    public function acceptsHost(string $websiteToken, string $host): bool;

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
