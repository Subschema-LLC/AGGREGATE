<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Entities\TrafficClass\LogRequestRules;
use App\Service\PrivacySanitizer;

/** The real sanitizer, with excluded paths given by the test and one refused host. */
final class TestLogRequestRules implements LogRequestRules
{
    /** @param list<string> $excluded */
    public function __construct(private readonly array $excluded = [])
    {
    }

    public function acceptsHost(string $websiteToken, string $host): bool
    {
        return $host !== 'other.example';
    }

    public function sanitize(string $path): ?string
    {
        return preg_match('//u', $path) === 1
            ? (new PrivacySanitizer())->sanitizePagePath($path)
            : null;
    }

    public function isExcluded(string $websiteToken, string $sanitizedPath): bool
    {
        return in_array($sanitizedPath, $this->excluded, true);
    }
}
