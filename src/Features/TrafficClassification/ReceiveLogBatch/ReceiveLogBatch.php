<?php

declare(strict_types=1);

namespace App\Features\TrafficClassification\ReceiveLogBatch;

use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\LogBatchStore;
use App\Entities\TrafficClass\LogIngestionAccess;
use App\Entities\TrafficClass\LogIngestKeyStore;
use App\Entities\TrafficClass\LogIngestLimit;
use App\Entities\TrafficClass\LogLineClassifier;
use App\Entities\TrafficClass\LogRequestRules;
use App\Entities\TrafficClass\PublishedRanges;

/**
 * Authenticates and ingests one pushed HTTPS access-log batch (up to 5 MiB,
 * plain or gzip-compressed), skipping bad lines and acknowledging duplicates.
 */
final class ReceiveLogBatch
{
    public const MAX_COMPRESSED_BYTES = 5242880;
    public const MAX_DECOMPRESSED_BYTES = 5242880;

    public function __construct(
        private readonly PublishedRanges $ranges,
        private readonly BotUserAgents $bots,
        private readonly LogBatchStore $store,
        private readonly LogIngestKeyStore $keys,
        private readonly LogIngestionAccess $access,
        private readonly LogRequestRules $rules,
        private readonly LogIngestLimit $limit,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->access->isFeatureEnabled();
    }

    public function receive(
        #[\SensitiveParameter] string $rawSecret,
        string $body,
        string $contentEncoding,
        string $requestedWebsite,
        \DateTimeImmutable $now,
    ): LogBatchResponse {
        if (!$this->access->isFeatureEnabled()) {
            return new LogBatchResponse(404, ['error' => 'Not found.']);
        }
        $key = $rawSecret === '' ? null : $this->keys->authenticate($rawSecret, $now);
        if ($key === null) {
            return new LogBatchResponse(401, ['error' => 'Invalid or expired log ingestion key.']);
        }
        $wait = $this->limit->secondsToWait($key->id);
        if ($wait > 0) {
            return new LogBatchResponse(
                429,
                ['error' => 'Too many batches from this key. Send fewer, larger ones.'],
                ['Retry-After' => (string) $wait],
            );
        }
        if ($requestedWebsite !== '' && !hash_equals($key->websiteToken, $requestedWebsite)) {
            return new LogBatchResponse(403, ['error' => 'Key does not belong to this website.']);
        }
        $rejection = $this->access->rejectionReason($key->websiteToken);
        if ($rejection !== null) {
            return new LogBatchResponse(403, ['error' => $rejection]);
        }
        if (strlen($body) > self::MAX_COMPRESSED_BYTES) {
            return new LogBatchResponse(413, ['error' => 'Request body exceeds 5 MiB limit.']);
        }

        $decoded = self::decodeBody($body, $contentEncoding);
        if ($decoded instanceof LogBatchResponse) {
            return $decoded;
        }

        $lines = [];
        foreach (preg_split('/\r?\n/', $decoded) ?: [] as $line) {
            if (trim($line) !== '') {
                $lines[] = $line;
            }
        }

        $nowUtc = $now->setTimezone(new \DateTimeZone('UTC'));
        $oldestAllowed = $nowUtc->modify('-'.$this->store->retentionDays().' days');
        $classifier = new LogLineClassifier($this->ranges, $this->bots, $this->rules);
        $summary = [
            'total_lines' => count($lines),
            'malformed_lines' => 0,
            'skipped_lines' => 0,
            'skipped_other_host' => 0,
            'skipped_timestamp' => 0,
            'skipped_no_user_agent' => 0,
            'skipped_old' => 0,
            'skipped_future' => 0,
            'human_requests' => 0,
            'automated_requests' => 0,
            'events_saved' => 0,
        ];
        $events = [];
        foreach ($lines as $line) {
            $result = $classifier->classify($key->websiteToken, $line, $nowUtc, $oldestAllowed);
            if (is_string($result)) {
                $summary[$result]++;
                continue;
            }
            $summary['automated_requests']++;
            $events[] = $result;
        }

        if ($lines === []) {
            return new LogBatchResponse(200, ['status' => 'ok', 'duplicate' => false] + $summary);
        }

        $fingerprint = $this->store->fingerprint($key->websiteToken, implode("\n", $lines));
        $saved = $this->store->saveBatch($key->websiteToken, $fingerprint, $events, $nowUtc);
        $summary['events_saved'] = $saved ? count($events) : 0;

        return new LogBatchResponse(200, [
            'status' => 'ok',
            'duplicate' => !$saved,
        ] + $summary);
    }

    private static function decodeBody(
        string $body,
        string $contentEncoding,
    ): string|LogBatchResponse {
        $encoding = strtolower(trim($contentEncoding));
        if ($encoding === '' || $encoding === 'identity') {
            return $body;
        }
        if ($encoding !== 'gzip') {
            return new LogBatchResponse(415, ['error' => 'Unsupported Content-Encoding.']);
        }
        $decoded = @gzdecode($body, self::MAX_DECOMPRESSED_BYTES + 1);
        if ($decoded === false) {
            return new LogBatchResponse(400, ['error' => 'Invalid gzip payload.']);
        }
        if (strlen($decoded) > self::MAX_DECOMPRESSED_BYTES) {
            return new LogBatchResponse(413, ['error' => 'Decompressed body exceeds 5 MiB limit.']);
        }

        return $decoded;
    }
}
