<?php

declare(strict_types=1);

namespace App\Entities\McpActivity;

/**
 * What an AI app asked of an MCP server. The names describe the activity rather
 * than copying the protocol's method names, which change between its versions.
 */
enum ActivityKind: string
{
    /** Content was returned: a page of the website, or a named resource. */
    case ContentRead = 'content_read';
    /** Any other tool call. */
    case ToolCall = 'tool_call';
    /** The main file of a skill the server offers was read. */
    case SkillLoad = 'skill_load';
    /** A handshake, or a listing of what the server offers. Never counted as use. */
    case Discovery = 'discovery';

    /** The event name a request of this kind is stored under. */
    public function eventName(): string
    {
        return 'mcp_'.$this->value;
    }

    /** The path a name is stored under, or null for discovery, which has no name. */
    public function pathPrefix(): ?string
    {
        return match ($this) {
            self::ContentRead => '/mcp/resources/',
            self::ToolCall => '/mcp/tools/',
            self::SkillLoad => '/mcp/skills/',
            self::Discovery => null,
        };
    }
}
