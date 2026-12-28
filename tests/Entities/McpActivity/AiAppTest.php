<?php

declare(strict_types=1);

namespace App\Tests\Entities\McpActivity;

use App\Entities\McpActivity\AiApp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AiAppTest extends TestCase
{
    #[DataProvider('statedNames')]
    public function testAStatedNameBecomesACodeFromTheList(?string $stated, string $code): void
    {
        self::assertSame($code, AiApp::fromStatedName($stated));
    }

    public static function statedNames(): iterable
    {
        yield ['claude-ai', 'claude'];
        yield ['claude-code', 'claude_code'];
        yield ['ChatGPT', 'chatgpt'];
        yield ['openai-mcp', 'chatgpt'];
        yield ['cursor-vscode', 'cursor'];
        yield ['Visual Studio Code', 'vs_code'];
        yield ['gemini-cli-mcp-client', 'gemini'];
        yield ['Ann Lee\'s private agent', 'other'];
        yield ['', 'not_stated'];
        yield [null, 'not_stated'];
        // A code sent back unchanged stays itself.
        yield ['claude_code', 'claude_code'];
        yield ['vs_code', 'vs_code'];
        yield ['other', 'other'];
        yield ['not_stated', 'not_stated'];
    }
}
