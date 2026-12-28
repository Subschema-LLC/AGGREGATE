<?php

declare(strict_types=1);

namespace App\Tests\Features\McpActivity;

use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\ActivityStore;
use App\Entities\McpActivity\OwnWebsite;
use App\Features\McpActivity\RecordOwnActivity\RecordOwnActivity;
use App\Tests\Support\ActivityDatabase;
use App\Tests\Support\TestLogRequestRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

final class RecordOwnActivityTest extends TestCase
{
    private const CALL = ['method' => 'tools/call', 'params' => ['name' => 'query_view', 'arguments' => ['view' => 'marker-word']]];

    private ActivityDatabase $database;

    protected function setUp(): void
    {
        $this->database = new ActivityDatabase();
    }

    /** @param array<string, mixed> $message @param array<string, mixed> $answer @param list<string>|null $expected */
    #[DataProvider('requests')]
    public function testCountsEachRequestOnceUnderItsKind(array $message, array $answer, ?string $app, ?array $expected): void
    {
        $this->record($message, $answer, $app);

        $rows = $this->database->connection->fetchAllAssociative('SELECT * FROM events');
        self::assertSame(
            $expected === null ? [] : [$expected],
            array_map(static fn (array $row): array => [$row['event_name'], $row['url'], $row['custom_data']], $rows),
        );
        self::assertStringNotContainsString('marker-word', $this->database->dump());
    }

    public static function requests(): iterable
    {
        $done = ['result' => ['isError' => false, 'content' => ['marker-word']]];
        yield 'a tool call' => [self::CALL, $done, 'Claude', ['mcp_tool_call', '/mcp/tools/query_view', '{"mcp_app":"claude","mcp_outcome":"ok"}']];
        yield 'a tool call that failed' => [self::CALL, ['result' => ['isError' => true]], null, ['mcp_tool_call', '/mcp/tools/query_view', '{"mcp_app":"not_stated","mcp_outcome":"error"}']];
        yield 'a tool that does not exist' => [['method' => 'tools/call', 'params' => ['name' => 'marker-word']], ['error' => ['code' => -32602]], null, null];
        yield 'the guide' => [['method' => 'resources/read', 'params' => ['uri' => 'aggregate://guide']], $done, 'ChatGPT', ['mcp_content_read', '/mcp/resources/guide', '{"mcp_app":"chatgpt","mcp_outcome":"ok"}']];
        yield 'a view' => [['method' => 'resources/read', 'params' => ['uri' => 'aggregate://views/bi_anonymous_daily_v1']], $done, null, ['mcp_content_read', '/mcp/resources/views/bi_anonymous_daily_v1', '{"mcp_app":"not_stated","mcp_outcome":"ok"}']];
        yield 'a resource it may not read' => [['method' => 'resources/read', 'params' => ['uri' => 'aggregate://views/marker-word']], ['error' => []], null, null];
        yield 'a handshake, which names the app' => [['method' => 'initialize', 'params' => ['clientInfo' => ['name' => 'cursor-vscode', 'version' => 'marker-word']]], $done, null, ['mcp_discovery', '/mcp/discovery', '{"mcp_app":"cursor","mcp_outcome":"ok"}']];
        yield 'a listing' => [['method' => 'tools/list'], $done, 'Claude', ['mcp_discovery', '/mcp/discovery', '{"mcp_app":"claude","mcp_outcome":"ok"}']];
        yield 'a ping' => [['method' => 'ping'], $done, 'Claude', null];
        yield 'not a request at all' => [[], ['error' => []], null, null];
    }

    public function testStoresTheHourAndNoBatchRecord(): void
    {
        $this->record(self::CALL, ['result' => []]);

        self::assertSame('2026-12-28 10:00:00', $this->database->connection->fetchOne('SELECT created_at FROM events'));
        self::assertSame('own-server', $this->database->connection->fetchOne('SELECT website_token FROM events'));
        self::assertSame(0, (int) $this->database->connection->fetchOne('SELECT COUNT(*) FROM processing_tasks'));
    }

    public function testCountsNothingUnlessTheFeatureAWebsiteAndItsRulesAllowIt(): void
    {
        $this->record(self::CALL, ['result' => []], enabled: false);
        $this->record(self::CALL, ['result' => []], website: null);
        $this->record(self::CALL, ['result' => []], rejection: 'Strict.');
        $this->record(self::CALL, ['result' => []], excluded: ['/mcp/tools/query_view']);

        self::assertSame(0, (int) $this->database->connection->fetchOne('SELECT COUNT(*) FROM events'));
    }

    public function testAFailureToStoreIsLoggedWithoutTheRequestAndNeverThrown(): void
    {
        $store = $this->createStub(ActivityStore::class);
        $store->method('save')->willThrowException(new \RuntimeException('marker-word'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects(self::once())->method('warning')
            ->with(self::anything(), ['exception_class' => \RuntimeException::class]);

        $this->record(self::CALL, ['result' => []], store: $store, logger: $logger);
    }

    /**
     * @param array<string, mixed> $message
     * @param array<string, mixed> $answer
     * @param list<string>         $excluded
     */
    private function record(
        array $message,
        array $answer,
        ?string $app = null,
        bool $enabled = true,
        ?string $website = 'own-server',
        ?string $rejection = null,
        array $excluded = [],
        ?ActivityStore $store = null,
        ?LoggerInterface $logger = null,
    ): void {
        $own = $this->createStub(OwnWebsite::class);
        $own->method('token')->willReturn($website);
        $access = $this->createStub(ActivityAccess::class);
        $access->method('isFeatureEnabled')->willReturn($enabled);
        $access->method('rejectionReason')->willReturn($rejection);

        (new RecordOwnActivity(
            $own,
            $access,
            new TestLogRequestRules($excluded),
            $store ?? $this->database->store,
            $logger ?? new NullLogger(),
        ))->record($message, $answer, $app, new \DateTimeImmutable('2026-12-28T10:41:17Z'));
    }
}
