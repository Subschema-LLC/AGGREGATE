<?php

declare(strict_types=1);

namespace App\Integrations\TrafficLogs;

use App\Entities\TrafficClass\LogBatchStore;
use App\Entities\TrafficClass\LogEventRecord;
use App\Entities\TrafficClass\LogTimestamp;
use App\Entities\TrafficClass\TrackingSource;
use App\Entity\Event;
use App\Service\AnalyticsDataLifecyclePolicy;
use App\Service\EventRowWriter;
use App\Service\Operations\ProcessingTasks;
use App\Service\Operations\TaskTrigger;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Saves deduplicated access-log batches using processing_tasks (task_type
 * "log_batch", lock_key "log_batch:<hmac>") in the same transaction as events.
 * A batch's time is kept to the hour, like its events: a batch pushed as the
 * request happens would otherwise record the visit's exact moment.
 */
final class TaskLogBatchStore implements LogBatchStore
{
    public const TASK_TYPE = 'log_batch';

    public function __construct(
        private readonly Connection $connection,
        private readonly ProcessingTasks $tasks,
        private readonly EventRowWriter $writer,
        private readonly AnalyticsDataLifecyclePolicy $lifecyclePolicy,
        #[Autowire('%kernel.secret%')]
        private readonly string $appSecret,
    ) {
    }

    public function fingerprint(string $websiteToken, string $rawBatch): string
    {
        return hash_hmac('sha256', $websiteToken."\0".$rawBatch, $this->appSecret);
    }

    public function saveBatch(
        string $websiteToken,
        string $fingerprint,
        array $events,
        \DateTimeImmutable $now,
    ): bool {
        try {
            $this->connection->transactional(function () use (
                $websiteToken,
                $fingerprint,
                $events,
                $now,
            ): void {
                $this->tasks->recordCompletedBatch(
                    self::TASK_TYPE,
                    $websiteToken,
                    self::TASK_TYPE.':'.$fingerprint,
                    TaskTrigger::command(),
                    LogTimestamp::startOfHour($now),
                    count($events),
                    null,
                    $fingerprint,
                );

                foreach ($events as $record) {
                    $this->writer->insert(self::toEvent($record));
                }
            });
        } catch (UniqueConstraintViolationException) {
            // Caught outside transactional() so PostgreSQL rolls back cleanly.
            return false;
        }

        return true;
    }

    public function retentionDays(): int
    {
        $days = $this->lifecyclePolicy->getProcessingTasksRetentionDays();

        return $days > 0
            ? $days
            : AnalyticsDataLifecyclePolicy::DEFAULT_PROCESSING_TASKS_RETENTION_DAYS;
    }

    private static function toEvent(LogEventRecord $record): Event
    {
        $customData = ['confidence' => $record->confidence];
        if ($record->operator !== null && $record->operator !== '') {
            $customData['operator'] = $record->operator;
        }

        $event = new Event();
        $event->setWebsiteToken($record->websiteToken)
            ->setEventName($record->eventName)
            ->setUrl(substr($record->path, 0, 512))
            ->setReferrer('unknown')
            ->setPrivacyMode('anonymous')
            ->setTrackingSource(TrackingSource::LOG)
            ->setDeviceClass('bot')
            ->setViewportBucket('unknown')
            ->setCreatedAt($record->hourStart)
            ->setApprovedAnonymousCustomData($customData);

        return $event;
    }
}
