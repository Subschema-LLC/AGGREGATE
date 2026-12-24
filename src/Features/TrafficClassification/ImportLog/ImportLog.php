<?php

declare(strict_types=1);

namespace App\Features\TrafficClassification\ImportLog;

use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\Classifier;
use App\Entities\TrafficClass\KnownAgents;
use App\Entities\TrafficClass\LogAutomation;
use App\Entities\TrafficClass\LogBatchStore;
use App\Entities\TrafficClass\LogEventRecord;
use App\Entities\TrafficClass\LogIngestionAccess;
use App\Entities\TrafficClass\LogLineParser;
use App\Entities\TrafficClass\LogRequestFilter;
use App\Entities\TrafficClass\LogTimestamp;
use App\Entities\TrafficClass\PublishedRanges;
use App\Entities\TrafficClass\Signals;

/**
 * Streams access-log lines in fixed-size batches, classifies them in memory,
 * discards addresses, User-Agents, query strings and humans, and saves each
 * batch atomically with deduplication via LogBatchStore.
 */
final class ImportLog
{
    public const DEFAULT_BATCH_SIZE = 500;

    public function __construct(
        private readonly PublishedRanges $ranges,
        private readonly BotUserAgents $bots,
        private readonly LogBatchStore $store,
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
     *     skipped_old: int,
     *     skipped_future: int,
     *     skipped_timestamp: int,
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
        int $batchSize = self::DEFAULT_BATCH_SIZE,
        bool $dryRun = false,
    ): array {
        $batchSize = max(1, min(5000, $batchSize));
        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'));
        $oldestAllowed = $nowUtc->modify('-'.$this->store->retentionDays().' days');
        $summary = [
            'total_lines' => 0,
            'malformed_lines' => 0,
            'skipped_lines' => 0,
            'skipped_old' => 0,
            'skipped_future' => 0,
            'skipped_timestamp' => 0,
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
            if (count($batch) >= $batchSize) {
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
        $parsed = LogLineParser::parse($rawLine);
        if ($parsed === null) {
            $summary['malformed_lines']++;

            return null;
        }
        $path = LogRequestFilter::pagePath($parsed);
        if ($path === null) {
            $summary['skipped_lines']++;

            return null;
        }
        $timestamp = LogTimestamp::parse($parsed->timestamp);
        if ($timestamp === null) {
            $summary['skipped_timestamp']++;

            return null;
        }
        if ($timestamp < $oldestAllowed) {
            $summary['skipped_old']++;

            return null;
        }
        if ($timestamp > $now) {
            $summary['skipped_future']++;

            return null;
        }
        $signals = new Signals(
            knownAgent: KnownAgents::match($parsed->userAgent),
            botUserAgent: $parsed->userAgent !== '' && $this->bots->isBot($parsed->userAgent),
            automationReported: false,
            ranges: $parsed->ip === '' ? [] : $this->ranges->sourcesContaining($parsed->ip),
        );
        $result = LogAutomation::refine(Classifier::classify($signals), $parsed->userAgent);
        if (!$result->class->isAutomated()) {
            $summary['human_requests']++;

            return null;
        }
        $summary['automated_requests']++;

        return new LogEventRecord(
            websiteToken: $websiteToken,
            eventName: 'log_'.$result->class->value,
            path: $path,
            hourStart: LogTimestamp::startOfHour($timestamp),
            confidence: $result->confidence->value,
            operator: $result->operator,
        );
    }
}
