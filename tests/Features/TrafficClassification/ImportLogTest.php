<?php

declare(strict_types=1);

namespace App\Tests\Features\TrafficClassification;

use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\PublishedRanges;
use App\Features\TrafficClassification\ImportLog\ImportLog;
use App\Integrations\TrafficLogs\TaskLogBatchStore;
use App\Service\AnalyticsDataLifecyclePolicy;
use App\Service\EventRowWriter;
use App\Service\Operations\AuditTrail;
use App\Service\Operations\ProcessingTasks;
use App\Tests\Support\TestLogRequestRules;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;

final class ImportLogTest extends TestCase
{
    private Connection $connection;
    private ProcessingTasks $tasks;
    private ImportLog $importer;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection([
            'driver' => 'pdo_sqlite',
            'memory' => true,
        ]);
        $this->connection->executeStatement(<<<'SQL'
CREATE TABLE events (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    website_token VARCHAR(191) NOT NULL,
    event_name VARCHAR(191) NOT NULL,
    url TEXT NOT NULL,
    referrer TEXT,
    generalized_user_agent VARCHAR(191),
    privacy_mode VARCHAR(20) NOT NULL DEFAULT 'anonymous',
    tracking_source VARCHAR(20) NOT NULL DEFAULT 'tracker',
    device_class VARCHAR(20) NOT NULL DEFAULT 'unknown',
    viewport_bucket VARCHAR(20) NOT NULL DEFAULT 'unknown',
    geo_area VARCHAR(16),
    screen_width INTEGER,
    visitor_id VARCHAR(191),
    session_id VARCHAR(191),
    consent_state VARCHAR(20),
    custom_data TEXT,
    goal_event VARCHAR(191),
    created_at DATETIME NOT NULL,
    archived_at DATETIME
)
SQL);
        $this->connection->executeStatement(<<<'SQL'
CREATE TABLE processing_tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    task_type VARCHAR(64) NOT NULL,
    subject VARCHAR(191),
    status VARCHAR(16) NOT NULL,
    triggered_by VARCHAR(16) NOT NULL,
    requested_by VARCHAR(191),
    lock_key VARCHAR(255) UNIQUE,
    started_at DATETIME NOT NULL,
    finished_at DATETIME,
    row_count BIGINT,
    external_id VARCHAR(191),
    details TEXT,
    fingerprint VARCHAR(64)
)
SQL);
        $this->connection->executeStatement(<<<'SQL'
CREATE TABLE audit_trail (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    category VARCHAR(32) NOT NULL,
    action VARCHAR(64) NOT NULL,
    outcome VARCHAR(16) NOT NULL,
    occurred_at DATETIME NOT NULL,
    subject VARCHAR(191),
    actor VARCHAR(191),
    task_id BIGINT,
    details TEXT
)
SQL);

        $audit = new AuditTrail($this->connection);
        $this->tasks = new ProcessingTasks($this->connection, $audit);
        $configDir = sys_get_temp_dir().'/aggregate-import-log-'.bin2hex(random_bytes(4));
        mkdir($configDir, 0700, true);
        $loader = new \App\Service\AggregateConfigLoader($configDir, 'test');
        $policy = new AnalyticsDataLifecyclePolicy($loader);
        @rmdir($configDir);
        $store = new TaskLogBatchStore(
            $this->connection,
            $this->tasks,
            new EventRowWriter($this->connection),
            $policy,
            'test-secret-key',
        );
        $ranges = $this->createStub(PublishedRanges::class);
        $ranges->method('sourcesContaining')->willReturn([]);
        $bots = $this->createStub(BotUserAgents::class);
        $bots->method('isBot')->willReturn(false);

        $this->importer = new ImportLog($ranges, $bots, $store, new TestLogRequestRules(['/private']));
        $this->now = new \DateTimeImmutable('2026-12-24 12:30:00', new \DateTimeZone('UTC'));
    }

    public function testABatchRecordKeepsItsTimeToTheHour(): void
    {
        $this->importer->import('site-a', [
            $this->combined('24/Dec/2026:12:29:41 +0000', '/docs', 'GPTBot/1.0'),
        ], new \DateTimeImmutable('2026-12-24 12:29:42', new \DateTimeZone('UTC')));

        self::assertSame(
            [['started_at' => '2026-12-24 12:00:00', 'finished_at' => '2026-12-24 12:00:00']],
            $this->connection->fetchAllAssociative(
                'SELECT started_at, finished_at FROM processing_tasks',
            ),
        );
    }

    public function testSkipsRequestsToAnotherWebsitesHost(): void
    {
        $line = '{"method":"GET","uri":"/a","status":200,"user_agent":"GPTBot/1.0",'
            .'"time":"2026-12-24T10:00:00Z","host":"%s"}';

        $summary = $this->importer->import('site-a', [
            sprintf($line, 'site-a.example'),
            sprintf($line, '-'),
            sprintf($line, 'other.example'),
        ], $this->now);

        self::assertSame(2, $summary['events_saved']);
        self::assertSame(1, $summary['skipped_other_host']);
    }

    public function testAcceptsASenderWhoseClockRunsSlightlyAhead(): void
    {
        $now = new \DateTimeImmutable('2026-12-24 12:58:00', new \DateTimeZone('UTC'));

        $summary = $this->importer->import('site-a', [
            $this->combined('24/Dec/2026:13:02:59 +0000', '/ahead', 'GPTBot/1.0'),
            $this->combined('24/Dec/2026:13:03:01 +0000', '/future', 'GPTBot/1.0'),
        ], $now);

        self::assertSame(1, $summary['events_saved']);
        self::assertSame(1, $summary['skipped_future']);
        // The next hour has not begun here, so the row belongs to this one.
        self::assertSame(
            '2026-12-24 12:00:00',
            $this->connection->fetchOne('SELECT created_at FROM events'),
        );
    }

    public function testSameFileImportedTwiceAddsRowsOnceAndWritesNoBatchAuditEntries(): void
    {
        $lines = [
            $this->combined('24/Dec/2026:10:15:23 +0000', '/docs?token=secret', 'GPTBot/1.0'),
            $this->combined('24/Dec/2026:10:20:00 +0000', '/llms.txt', 'curl/8.5.0'),
            $this->combined(
                '24/Dec/2026:10:25:00 +0000',
                '/about',
                'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36',
            ),
        ];

        $first = $this->importer->import('site-a', $lines, $this->now);
        $second = $this->importer->import('site-a', $lines, $this->now);

        self::assertSame(1, $first['batches_saved']);
        self::assertSame(0, $first['batches_duplicate']);
        self::assertSame(2, $first['events_saved']);
        self::assertSame(1, $first['human_requests']);

        self::assertSame(0, $second['batches_saved']);
        self::assertSame(1, $second['batches_duplicate']);
        self::assertSame(0, $second['events_saved']);

        $events = $this->connection->fetchAllAssociative('SELECT * FROM events ORDER BY id');
        self::assertCount(2, $events);
        self::assertSame('log', $events[0]['tracking_source']);
        self::assertSame('anonymous', $events[0]['privacy_mode']);
        self::assertSame('log_crawler', $events[0]['event_name']);
        self::assertSame('/docs', $events[0]['url']);
        self::assertSame('2026-12-24 10:00:00', $events[0]['created_at']);
        self::assertSame('log_automation', $events[1]['event_name']);
        self::assertStringNotContainsString('token=secret', json_encode($events));
        self::assertStringNotContainsString('203.0.113.10', json_encode($events));

        $batchRows = $this->connection->fetchAllAssociative(
            "SELECT task_type, status, lock_key, fingerprint FROM processing_tasks WHERE task_type = 'log_batch'",
        );
        self::assertCount(1, $batchRows);
        self::assertSame('succeeded', $batchRows[0]['status']);
        self::assertNotNull($batchRows[0]['lock_key']);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM audit_trail'));
    }

    public function testStoresPathsAsTheTrackerDoesAndSkipsExcludedOnes(): void
    {
        $lines = [];
        foreach ([
            '/account/jane.doe@example.com',
            '/orders/123456;jsessionid=ABC',
            'http://www.example.com/docs?token=secret',
            '//docs',
            "/caf\xE9",
            '/private?x=1',
            '/%70rivate',
        ] as $target) {
            $lines[] = $this->combined('24/Dec/2026:10:00:00 +0000', $target, 'GPTBot/1.0');
        }

        $summary = $this->importer->import('site-a', $lines, $this->now);

        self::assertSame(3, $summary['skipped_lines'], 'both /private spellings and the invalid bytes');
        self::assertSame(
            ['/account/_redacted', '/orders/_redacted', '/docs', '/docs'],
            $this->connection->fetchFirstColumn('SELECT url FROM events ORDER BY id'),
        );
    }

    public function testALogWithoutUserAgentsRecordsNobody(): void
    {
        $line = '203.0.113.10 - - [24/Dec/2026:10:00:00 +0000] "GET /pricing HTTP/1.1" 200 5';

        $summary = $this->importer->import('site-a', [$line, $line], $this->now);

        self::assertSame(2, $summary['skipped_no_user_agent']);
        self::assertSame(0, $summary['automated_requests']);
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM events'));
    }

    public function testOldAndFutureLinesAreSkipped(): void
    {
        $lines = [
            $this->combined('01/Sep/2026:10:00:00 +0000', '/old', 'GPTBot/1.0'),
            $this->combined('25/Dec/2026:10:00:00 +0000', '/future', 'GPTBot/1.0'),
            $this->combined('24/Dec/2026:11:00:00 +0000', '/now', 'GPTBot/1.0'),
        ];

        $summary = $this->importer->import('site-a', $lines, $this->now);

        self::assertSame(1, $summary['skipped_old']);
        self::assertSame(1, $summary['skipped_future']);
        self::assertSame(1, $summary['events_saved']);
    }

    public function testPartialRetrySkipsSavedBatchAndSavesNewBatch(): void
    {
        $batchOne = array_fill(
            0,
            ImportLog::BATCH_SIZE,
            $this->combined('24/Dec/2026:10:00:00 +0000', '/one', 'GPTBot/1.0'),
        );
        $batchTwo = [$this->combined('24/Dec/2026:11:00:00 +0000', '/two', 'curl/8.5.0')];

        $first = $this->importer->import('site-a', $batchOne, $this->now);
        $retry = $this->importer->import('site-a', [...$batchOne, ...$batchTwo], $this->now);

        self::assertSame(ImportLog::BATCH_SIZE, $first['events_saved']);
        self::assertSame(1, $retry['batches_duplicate']);
        self::assertSame(1, $retry['batches_saved']);
        self::assertSame(1, $retry['events_saved']);
        self::assertSame(
            ImportLog::BATCH_SIZE + 1,
            (int) $this->connection->fetchOne('SELECT COUNT(*) FROM events'),
        );
    }

    public function testBatchResentAfterRetentionCleanupAddsNothing(): void
    {
        $lines = [$this->combined('24/Dec/2026:10:00:00 +0000', '/old-after-purge', 'GPTBot/1.0')];

        $first = $this->importer->import('site-a', $lines, $this->now);
        self::assertSame(1, $first['events_saved']);

        // Simulate 91 days later after processing_tasks retention purged the log_batch row.
        $this->connection->executeStatement("DELETE FROM processing_tasks WHERE task_type = 'log_batch'");
        $later = $this->now->modify('+91 days');

        $resent = $this->importer->import('site-a', $lines, $later);

        self::assertSame(0, $resent['events_saved']);
        self::assertSame(1, $resent['skipped_old']);
        self::assertSame(1, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM events'));
    }

    private function combined(string $timestamp, string $target, string $userAgent): string
    {
        return sprintf(
            '203.0.113.10 - - [%s] "GET %s HTTP/1.1" 200 123 "-" "%s"',
            $timestamp,
            $target,
            $userAgent,
        );
    }
}
