<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Delivery\Cli\TrafficClassification\ImportLogCommand;
use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\LogBatchStore;
use App\Entities\TrafficClass\PublishedRanges;
use App\Features\TrafficClassification\ImportLog\ImportLog;
use App\Service\Operations\AuditTrail;
use App\Service\Operations\ProcessingTasks;
use App\Tests\Support\TestLogRequestRules;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class ImportLogCommandTest extends TestCase
{
    public function testAFailedImportKeepsNoValueFromTheLogInItsJobRecord(): void
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $connection->executeStatement(<<<'SQL'
CREATE TABLE processing_tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT, task_type VARCHAR(64) NOT NULL, subject VARCHAR(191),
    status VARCHAR(16) NOT NULL, triggered_by VARCHAR(16) NOT NULL, requested_by VARCHAR(191),
    lock_key VARCHAR(255) UNIQUE, started_at DATETIME NOT NULL, finished_at DATETIME,
    row_count BIGINT, external_id VARCHAR(191), details TEXT, fingerprint VARCHAR(64)
)
SQL);
        $connection->executeStatement(<<<'SQL'
CREATE TABLE audit_trail (
    id INTEGER PRIMARY KEY AUTOINCREMENT, category VARCHAR(32) NOT NULL,
    operation VARCHAR(64) NOT NULL, outcome VARCHAR(16) NOT NULL, occurred_at DATETIME NOT NULL,
    subject VARCHAR(191), actor VARCHAR(191), processing_task_id BIGINT, details TEXT
)
SQL);
        $ranges = $this->createStub(PublishedRanges::class);
        $ranges->method('sourcesContaining')->willReturn([]);
        $store = $this->createStub(LogBatchStore::class);
        $store->method('retentionDays')->willReturn(30);
        $store->method('fingerprint')->willReturn('f');
        $store->method('saveBatch')->willThrowException(
            new \RuntimeException("Incorrect string value: '/visitor-page'"),
        );
        $file = (string) tempnam(sys_get_temp_dir(), 'aggregate-log-');
        file_put_contents($file, sprintf(
            '192.0.2.1 - - [%s] "GET /visitor-page HTTP/1.1" 200 1 "-" "GPTBot/1.0"'."\n",
            gmdate('d/M/Y:H:i:s').' +0000',
        ));
        $command = new Command('app:traffic:import-log');
        $command->setCode(new ImportLogCommand(
            new ImportLog(
                $ranges,
                $this->createStub(BotUserAgents::class),
                $store,
                new TestLogRequestRules(),
            ),
            new ProcessingTasks($connection, new AuditTrail($connection)),
        ));
        try {
            $exit = (new CommandTester($command))->execute(['file' => $file, '--website' => 's']);
        } finally {
            unlink($file);
        }

        self::assertSame(Command::FAILURE, $exit);
        $recorded = json_encode([
            $connection->fetchAllAssociative('SELECT * FROM processing_tasks'),
            $connection->fetchAllAssociative('SELECT * FROM audit_trail'),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        self::assertStringContainsString('RuntimeException', $recorded);
        self::assertStringNotContainsString('visitor-page', $recorded);
    }
}
