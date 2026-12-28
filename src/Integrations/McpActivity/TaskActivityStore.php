<?php

declare(strict_types=1);

namespace App\Integrations\McpActivity;

use App\Entities\McpActivity\Activity;
use App\Entities\McpActivity\ActivityStore;
use App\Entities\McpActivity\BatchId;
use App\Entities\TrafficClass\LogTimestamp;
use App\Service\EventRowWriter;
use App\Service\Operations\ProcessingTasks;
use App\Service\Operations\TaskTrigger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Stores activity as anonymous events, and each received batch as a
 * processing_tasks row in the same transaction (task_type "mcp_activity", lock_key
 * "mcp_activity:<hmac of website and batch ID>"), so a batch counts once. Both
 * keep their time to the hour: a batch sent as the request happens would
 * otherwise record its exact moment.
 */
final class TaskActivityStore implements ActivityStore
{
    public const TASK_TYPE = 'mcp_activity';

    public function __construct(
        private readonly Connection $connection,
        private readonly ProcessingTasks $tasks,
        private readonly EventRowWriter $writer,
        #[Autowire('%kernel.secret%')]
        private readonly string $appSecret,
    ) {
    }

    public function saveBatch(
        string $websiteToken,
        string $keyId,
        BatchId $batch,
        array $activities,
        \DateTimeImmutable $now,
    ): bool {
        $fingerprint = hash_hmac('sha256', $websiteToken."\0".$batch->value, $this->appSecret);
        $hour = LogTimestamp::startOfHour($now);
        try {
            $this->connection->transactional(function () use (
                $websiteToken,
                $keyId,
                $fingerprint,
                $activities,
                $hour,
            ): void {
                $this->tasks->recordCompletedBatch(
                    self::TASK_TYPE,
                    // Maintenance keeps the newest row of each subject, so the
                    // hour a key was last used outlives the older batches.
                    $keyId.':'.$websiteToken,
                    self::TASK_TYPE.':'.$fingerprint,
                    TaskTrigger::request(null),
                    $hour,
                    count($activities),
                    null,
                    $fingerprint,
                );
                $this->insert($websiteToken, $activities, $hour);
            });
        } catch (UniqueConstraintViolationException) {
            // Caught outside transactional() so PostgreSQL rolls back cleanly.
            return false;
        }

        return true;
    }

    public function save(
        string $websiteToken,
        Activity $activity,
        \DateTimeImmutable $now,
    ): void {
        $this->insert($websiteToken, [$activity], LogTimestamp::startOfHour($now));
    }

    public function lastReceived(): array
    {
        $hours = [];
        foreach ($this->tasks->latest(self::TASK_TYPE) as $subject => $runs) {
            $hours[explode(':', (string) $subject, 2)[0]] = $runs['attempt']['started_at'];
        }

        return $hours;
    }

    /** @param list<Activity> $activities */
    private function insert(
        string $websiteToken,
        array $activities,
        \DateTimeImmutable $hour,
    ): void {
        foreach ($activities as $activity) {
            $this->writer->insert(ActivityEvent::from($websiteToken, $activity, $hour));
        }
    }
}
