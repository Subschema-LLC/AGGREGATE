<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/**
 * One request to an MCP server, reduced to what is stored. It has no place for
 * inputs, results, a person, a session, an address or a time.
 */
final readonly class Activity
{
    public const DISCOVERY_PATH = '/mcp/discovery';
    private const MAX_PAGE = 2048;
    /** Words joined by single dots, dashes, underscores or slashes. */
    private const NAME = '#^[A-Za-z0-9_]+(?:[./-][A-Za-z0-9_-]+)*$#D';
    private const MAX_NAME = 128;

    private function __construct(
        public ActivityKind $kind,
        public string $path,
        public string $app,
        public ActivityOutcome $outcome,
    ) {
    }

    /** Content that also has a page, under the page's own path; null when it is not a path. */
    public static function ofPage(string $page, ?string $app, ActivityOutcome $outcome): ?self
    {
        return preg_match('#^/(?!/)#', $page) === 1 && strlen($page) <= self::MAX_PAGE
            ? new self(ActivityKind::ContentRead, $page, AiApp::fromStatedName($app), $outcome)
            : null;
    }

    /** A tool, skill or resource by the name its server gave it; null when it cannot be one. */
    public static function named(
        ActivityKind $kind,
        string $name,
        ?string $app,
        ActivityOutcome $outcome,
    ): ?self {
        $prefix = $kind->pathPrefix();
        $valid = $prefix !== null
            && strlen($name) <= self::MAX_NAME
            && preg_match(self::NAME, $name) === 1;

        return $valid
            ? new self($kind, $prefix.$name, AiApp::fromStatedName($app), $outcome)
            : null;
    }

    public static function discovery(?string $app, ActivityOutcome $outcome): self
    {
        $app = AiApp::fromStatedName($app);

        return new self(ActivityKind::Discovery, self::DISCOVERY_PATH, $app, $outcome);
    }

    /** The same request under its path as the collection rules store it. */
    public function at(string $sanitizedPath): self
    {
        return new self($this->kind, $sanitizedPath, $this->app, $this->outcome);
    }
}
