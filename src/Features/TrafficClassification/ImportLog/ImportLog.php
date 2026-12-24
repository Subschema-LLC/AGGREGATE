<?php

declare(strict_types=1);

namespace App\Features\TrafficClassification\ImportLog;

use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\LogBatchStore;
use App\Entities\TrafficClass\LogEventRecord;
use App\Entities\TrafficClass\LogIngestionAccess;
use App\Entities\TrafficClass\LogLineClassifier;
use App\Entities\TrafficClass\LogRequestRules;
use App\Entities\TrafficClass\PublishedRanges;

/**
 * Streams access-log lines in fixed-size batches, classifies them in memory,
 * discards addresses, User-Agents, query strings and humans, and saves each
 * batch atomically with deduplication via LogBatchStore.
 */
final class ImportLog
{
    /** Changing this counts again any file imported before the change. */
    public const BATCH_SIZE = 500;

    public function __construct(
        private readonly PublishedRanges $ranges,
        private readonly BotUserAgents $bots,
        private readonly LogBatchStore $store,
        private readonly LogRequestRules $rules,
        private readonly ?LogIngestionAccess $access = null,
    ) {
    }

    public function rejectionReason(string $websiteToken): ?string
    {
        return $this->access?->rejectionReason($websiteToken);
    }

    /**
     * @param iterable<string> $lines
     *
     * @return array{
     *     total_lines: int,
     *     malformed_lines: int,
     *     skipped_lines: int,
     *     skipped_other_host: int,
     *     skipped_old: int,
     *     skipped_future: int,
     *     skipped_timestamp: int,
     *     skipped_no_user_agent: int,
     *     human_requests: int,
     *     automated_requests: int,
     *     events_saved: int,
     *     batches_saved: int,
     *     batches_duplicate: int
     * }
     */
    public function import(
        string $websiteToken,
        iterable $lines,
        \DateTimeImmutable $now,
        bool $dryRun = false,
    ): array {
        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'));
        $oldestAllowed = $nowUtc->modify('-'.$this->store->retentionDays().' days');
        $summary = [
            'total_lines' => 0,
            'malformed_lines' => 0,
            'skipped_lines' => 0,
            'skipped_other_host' => 0,
            'skipped_old' => 0,
            'skipped_future' => 0,
            'skipped_timestamp' => 0,
            'skipped_no_user_agent' => 0,
            'human_requests' => 0,
            'automated_requests' => 0,
            'events_saved' => 0,
            'batches_saved' => 0,
            'batches_duplicate' => 0,
        ];

        $batch = [];
        foreach ($lines as $rawLine) {
            if (trim($rawLine) === '') {
                continue;
            }
            $summary['total_lines']++;
            $batch[] = rtrim($rawLine, "\r\n");
            if (count($batch) >= self::BATCH_SIZE) {
                $this->processBatch(
                    $websiteToken,
                    $batch,
                    $nowUtc,
                    $oldestAllowed,
                    $dryRun,
                    $summary,
                );
                $batch = [];
            }
        }
        if ($batch !== []) {
            $this->processBatch($websiteToken, $batch, $nowUtc, $oldestAllowed, $dryRun, $summary);
        }

        return $summary;
    }

    /**
     * @param list<string> $batch
     * @param array<string, int> $summary
     */
    private function processBatch(
        string $websiteToken,
        array $batch,
        \DateTimeImmutable $now,
        \DateTimeImmutable $oldestAllowed,
        bool $dryRun,
        array &$summary,
    ): void {
        $events = [];
        foreach ($batch as $line) {
            $record = $this->classifyLine($websiteToken, $line, $now, $oldestAllowed, $summary);
            if ($record !== null) {
                $events[] = $record;
            }
        }
        if ($dryRun) {
            return;
        }
        $fingerprint = $this->store->fingerprint($websiteToken, implode("\n", $batch));
        if ($this->store->saveBatch($websiteToken, $fingerprint, $events, $now)) {
            $summary['batches_saved']++;
            $summary['events_saved'] += count($events);
        } else {
            $summary['batches_duplicate']++;
        }
    }

    /** @param array<string, int> $summary */
    private function classifyLine(
        string $websiteToken,
        string $rawLine,
        \DateTimeImmutable $now,
        \DateTimeImmutable $oldestAllowed,
        array &$summary,
    ): ?LogEventRecord {
        $result = (new LogLineClassifier($this->ranges, $this->bots, $this->rules))->classify(
            $websiteToken,
            $rawLine,
            $now,
            $oldestAllowed,
        );
        if (is_string($result)) {
            $summary[$result]++;

            return null;
        }
        $summary['automated_requests']++;

        return $result;
    }
}
