<?php

declare(strict_types=1);

namespace App\Tests\Entities\McpActivity;

use App\Entities\McpActivity\Activity;
use App\Entities\McpActivity\ActivityLine;
use App\Entities\McpActivity\SkippedLine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ActivityLineTest extends TestCase
{
    #[DataProvider('activity')]
    public function testEachKindGetsItsEventNameAndPath(string $line, array $expected): void
    {
        $activity = ActivityLine::read($line);

        self::assertInstanceOf(Activity::class, $activity);
        self::assertSame($expected, [
            $activity->kind->eventName(),
            $activity->path,
            $activity->app,
            $activity->outcome->value,
        ]);
    }

    public static function activity(): iterable
    {
        yield 'a page' => ['{"kind":"content_read","page":"/pricing","app":"claude","outcome":"ok"}', ['mcp_content_read', '/pricing', 'claude', 'ok']];
        yield 'content without a page' => ['{"kind":"content_read","name":"price-list","outcome":"ok"}', ['mcp_content_read', '/mcp/resources/price-list', 'not_stated', 'ok']];
        yield 'a tool' => ['{"kind":"tool_call","name":"search_listings","app":"openai-mcp","outcome":"error"}', ['mcp_tool_call', '/mcp/tools/search_listings', 'chatgpt', 'error']];
        yield 'a skill' => ['{"kind":"skill_load","name":"billing/refunds","outcome":"ok"}', ['mcp_skill_load', '/mcp/skills/billing/refunds', 'not_stated', 'ok']];
        yield 'discovery' => ['{"kind":"discovery","app":null,"outcome":"ok"}', ['mcp_discovery', '/mcp/discovery', 'not_stated', 'ok']];
    }

    #[DataProvider('unusableLines')]
    public function testALineThatDoesNotFitIsMalformed(string $line): void
    {
        self::assertSame(SkippedLine::Malformed, ActivityLine::read($line));
    }

    public static function unusableLines(): iterable
    {
        yield 'not JSON' => ['tool_call search'];
        yield 'a list' => ['["tool_call"]'];
        yield 'nothing in it' => ['{}'];
        yield 'an unknown kind' => ['{"kind":"prompt","name":"x","outcome":"ok"}'];
        yield 'no outcome' => ['{"kind":"tool_call","name":"x"}'];
        yield 'no name' => ['{"kind":"tool_call","outcome":"ok"}'];
        yield 'a name that is a number' => ['{"kind":"tool_call","name":5,"outcome":"ok"}'];
        yield 'words instead of a name' => ['{"kind":"tool_call","name":"find Ann Lee","outcome":"ok"}'];
        yield 'a name that climbs out of its path' => ['{"kind":"tool_call","name":"a/../../pricing","outcome":"ok"}'];
        yield 'a name that is too long' => ['{"kind":"tool_call","name":"'.str_repeat('a', 129).'","outcome":"ok"}'];
        yield 'a page for a tool' => ['{"kind":"tool_call","page":"/pricing","outcome":"ok"}'];
        yield 'a page on another host' => ['{"kind":"content_read","page":"https://example.com/x","outcome":"ok"}'];
        yield 'a page on another host without a scheme' => ['{"kind":"content_read","page":"//example.com/x","outcome":"ok"}'];
        yield 'both a page and a name' => ['{"kind":"content_read","page":"/x","name":"x","outcome":"ok"}'];
        yield 'a name for discovery' => ['{"kind":"discovery","name":"x","outcome":"ok"}'];
        yield 'a line that is too long' => ['{"kind":"discovery","outcome":"ok","app":"'.str_repeat('a', 5000).'"}'];
    }

    public function testALineWithAnyOtherFieldIsRefusedWhole(): void
    {
        foreach (['arguments', 'result', 'user', 'session_id', 'time', 'ip', 'Name'] as $field) {
            $line = json_encode(['kind' => 'tool_call', 'name' => 'search', 'outcome' => 'ok', $field => 'x']);

            self::assertSame(SkippedLine::UnknownField, ActivityLine::read((string) $line), $field);
        }
    }
}
