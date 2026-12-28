<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Integrations\McpActivity\TaskActivityStore;
use App\Service\EventRowWriter;
use App\Service\Operations\AuditTrail;
use App\Service\Operations\ProcessingTasks;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;

/** An in-memory database with the tables MCP activity is stored in, and the real store. */
final class ActivityDatabase
{
    public readonly Connection $connection;
    public readonly ProcessingTasks $tasks;
    public readonly TaskActivityStore $store;

    public function __construct()
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement(<<<'SQL'
CREATE TABLE events (
    id INTEGER PRIMARY KEY AUTOINCREMENT, website_token VARCHAR(191) NOT NULL, event_name VARCHAR(191) NOT NULL,
    url TEXT NOT NULL, referrer TEXT, generalized_user_agent VARCHAR(191), privacy_mode VARCHAR(20) NOT NULL,
    tracking_source VARCHAR(20) NOT NULL, device_class VARCHAR(20) NOT NULL, viewport_bucket VARCHAR(20) NOT NULL,
    geo_area VARCHAR(16), screen_width INTEGER, visitor_id VARCHAR(191), session_id VARCHAR(191),
    consent_state VARCHAR(20), custom_data TEXT, goal_event VARCHAR(191), created_at DATETIME NOT NULL, archived_at DATETIME
)
SQL);
        $this->connection->executeStatement(<<<'SQL'
CREATE TABLE processing_tasks (
    id INTEGER PRIMARY KEY AUTOINCREMENT, task_type VARCHAR(64) NOT NULL, subject VARCHAR(191), status VARCHAR(16) NOT NULL,
    triggered_by VARCHAR(16) NOT NULL, requested_by VARCHAR(191), lock_key VARCHAR(255) UNIQUE, started_at DATETIME NOT NULL,
    finished_at DATETIME, row_count BIGINT, external_id VARCHAR(191), details TEXT, fingerprint VARCHAR(64)
)
SQL);
        $this->tasks = new ProcessingTasks($this->connection, new AuditTrail($this->connection));
        $this->store = new TaskActivityStore(
            $this->connection,
            $this->tasks,
            new EventRowWriter($this->connection),
            'test-secret-key',
        );
    }

    /** Everything both tables hold, as text to search for what must not be there. */
    public function dump(): string
    {
        return json_encode([
            $this->connection->fetchAllAssociative('SELECT * FROM events'),
            $this->connection->fetchAllAssociative('SELECT * FROM processing_tasks'),
        ], JSON_THROW_ON_ERROR);
    }
}
