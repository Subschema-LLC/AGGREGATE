<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/**
 * Contract for the website entry that requests to Aggregate's own MCP server are
 * counted under. It has an entry of its own so that people asking about analytics
 * never mix with the use of a real site.
 */
interface OwnWebsite
{
    /** The chosen website's token, or null when own requests are not counted. */
    public function token(): ?string;

    /** @return array<string, string> token => name of each registered website */
    public function choices(): array;
}
