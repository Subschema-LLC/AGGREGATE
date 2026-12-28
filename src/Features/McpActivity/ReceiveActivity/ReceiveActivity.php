<?php

declare(strict_types=1);

namespace App\Features\McpActivity\ReceiveActivity;

use App\Entities\McpActivity\Activity;
use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\ActivityLimit;
use App\Entities\McpActivity\ActivityLine;
use App\Entities\McpActivity\ActivityStore;
use App\Entities\McpActivity\BatchId;
use App\Entities\McpActivity\SkippedLine;
use App\Entities\TrafficClass\IngestKeyStore;
use App\Entities\TrafficClass\LogRequestRules;

/**
 * Checks and stores one batch of activity from a website's MCP server, one JSON
 * object per line. Bad lines are skipped and counted, never quoted back, and a
 * batch sent again is acknowledged without being stored twice.
 */
final class ReceiveActivity
{
    public const MAX_BYTES = 65536;

    /** @param IngestKeyStore $keys the MCP activity keys, not the access-log ones */
    public function __construct(
        private readonly IngestKeyStore $keys,
        private readonly ActivityAccess $access,
        private readonly ActivityLimit $limit,
        private readonly LogRequestRules $rules,
        private readonly ActivityStore $store,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->access->isFeatureEnabled();
    }

    public function receive(
        #[\SensitiveParameter] string $secret,
        string $batchId,
        string $body,
        string $contentEncoding,
        \DateTimeImmutable $now,
    ): ActivityResponse {
        if (!$this->isEnabled()) {
            return ActivityResponse::refused(404, 'Not found.');
        }
        $key = $secret === '' ? null : $this->keys->authenticate($secret, $now);
        if ($key === null) {
            return ActivityResponse::refused(401, 'Invalid or expired MCP activity key.');
        }
        $wait = $this->limit->secondsToWait($key->id);
        if ($wait > 0) {
            $error = 'Too many batches from this key. Send fewer, larger ones.';

            return new ActivityResponse(
                429,
                ['error' => $error],
                ['Retry-After' => (string) $wait],
            );
        }
        $rejection = $this->access->rejectionReason($key->websiteToken);
        if ($rejection !== null) {
            return ActivityResponse::refused(403, $rejection);
        }
        if (!in_array(strtolower(trim($contentEncoding)), ['', 'identity'], true)) {
            return ActivityResponse::refused(415, 'Send the batch without compression.');
        }
        if (strlen($body) > self::MAX_BYTES) {
            return ActivityResponse::refused(413, 'Request body exceeds the 64 KiB limit.');
        }
        $batch = BatchId::fromHeader($batchId);
        if ($batch === null) {
            return ActivityResponse::refused(
                400,
                'Send a random X-Aggregate-Batch-Id of 16 to 64 letters, digits, - or _.',
            );
        }
        $lines = self::lines($body);
        if ($lines === []) {
            return ActivityResponse::refused(400, 'Send one JSON object per line.');
        }

        return $this->store($key->websiteToken, $key->id, $batch, $lines, $now);
    }

    /** @param list<string> $lines */
    private function store(
        string $website,
        string $keyId,
        BatchId $batch,
        array $lines,
        \DateTimeImmutable $now,
    ): ActivityResponse {
        $counts = array_fill_keys(array_column(SkippedLine::cases(), 'value'), 0);
        $activities = [];
        foreach ($lines as $line) {
            $result = $this->read($website, $line);
            if ($result instanceof SkippedLine) {
                ++$counts[$result->value];
                continue;
            }
            $activities[] = $result;
        }
        $saved = $this->store->saveBatch($website, $keyId, $batch, $activities, $now);

        return new ActivityResponse(200, [
            'status' => 'ok',
            'duplicate' => !$saved,
            'lines' => count($lines),
            'stored' => $saved ? count($activities) : 0,
        ] + $counts);
    }

    /** The website's own path cleaning and excluded paths apply, as for a visit. */
    private function read(string $website, string $line): Activity|SkippedLine
    {
        $activity = ActivityLine::read($line);
        if ($activity instanceof SkippedLine) {
            return $activity;
        }
        $path = $this->rules->sanitize($activity->path);
        if ($path === null) {
            return SkippedLine::Malformed;
        }

        return $this->rules->isExcluded($website, $path)
            ? SkippedLine::Excluded
            : $activity->at($path);
    }

    /** @return list<string> */
    private static function lines(string $body): array
    {
        $lines = [];
        foreach (explode("\n", $body) as $line) {
            $line = trim($line);
            if ($line !== '') {
                $lines[] = $line;
            }
        }

        return $lines;
    }
}
