<?php

declare(strict_types=1);

namespace App\Features\McpActivity\DescribeOwnActivity;

use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\OwnWebsite;

/**
 * What the API tokens page shows about counting requests to Aggregate's own MCP
 * server: the websites to choose from, and why nothing is counted when the chosen
 * one cannot be used, because that would otherwise look like nobody asking.
 */
final class DescribeOwnActivity
{
    public function __construct(
        private readonly OwnWebsite $website,
        private readonly ActivityAccess $access,
    ) {
    }

    /**
     * @return array{
     *     available: bool,
     *     websites: array<string, string>,
     *     problem: string|null
     * }
     */
    public function describe(): array
    {
        $available = $this->access->isFeatureEnabled();
        $chosen = $available ? $this->website->token() : null;

        return [
            'available' => $available,
            'websites' => $available ? $this->website->choices() : [],
            'problem' => $chosen === null ? null : $this->access->rejectionReason($chosen),
        ];
    }
}
