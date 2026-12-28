<?php

declare(strict_types=1);

namespace App\Features\McpActivity\RecordOwnActivity;

use App\Entities\McpActivity\Activity;
use App\Entities\McpActivity\ActivityKind;
use App\Entities\McpActivity\ActivityOutcome;

/**
 * What one answered JSON-RPC message to Aggregate's own MCP server counts as. Only
 * the method, a tool's name or a resource's address, and the stated app name are
 * read; a tool's arguments and the answer's contents never are.
 */
final class OwnRequest
{
    private const DISCOVERY = [
        'initialize', 'tools/list', 'resources/list', 'resources/templates/list',
    ];

    /**
     * Null when the request does not count: a ping, or one answered with a protocol
     * error, such as a call of a tool that does not exist. Its name could be
     * anything, so it is not kept. The audit trail leaves those calls out too.
     *
     * @param array<mixed>         $message the request
     * @param array<string, mixed> $answer  the server's answer to it
     * @param string|null          $app     the name the app signed in with, if it did
     */
    public static function read(array $message, array $answer, ?string $app): ?Activity
    {
        if (!isset($answer['result'])) {
            return null;
        }
        $method = $message['method'] ?? null;
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];
        if (in_array($method, self::DISCOVERY, true)) {
            $stated = $params['clientInfo']['name'] ?? null;

            return Activity::discovery(is_string($stated) ? $stated : $app, ActivityOutcome::Ok);
        }

        return match ($method) {
            'tools/call' => self::named(
                ActivityKind::ToolCall,
                $params['name'] ?? null,
                $app,
                ($answer['result']['isError'] ?? false) === true,
            ),
            'resources/read' => self::named(
                ActivityKind::ContentRead,
                self::resourceName($params['uri'] ?? null),
                $app,
                false,
            ),
            default => null,
        };
    }

    private static function named(
        ActivityKind $kind,
        mixed $name,
        ?string $app,
        bool $failed,
    ): ?Activity {
        $outcome = $failed ? ActivityOutcome::Error : ActivityOutcome::Ok;

        return is_string($name) ? Activity::named($kind, $name, $app, $outcome) : null;
    }

    /** aggregate://views/bi_anonymous_daily_v1 is the resource views/bi_anonymous_daily_v1. */
    private static function resourceName(mixed $uri): ?string
    {
        return is_string($uri) && str_contains($uri, '://') ? explode('://', $uri, 2)[1] : null;
    }
}
