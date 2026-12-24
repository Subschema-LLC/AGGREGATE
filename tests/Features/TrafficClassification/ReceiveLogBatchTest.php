<?php

declare(strict_types=1);

namespace App\Tests\Features\TrafficClassification;

use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\LogBatchStore;
use App\Entities\TrafficClass\LogEventRecord;
use App\Entities\TrafficClass\LogIngestionAccess;
use App\Entities\TrafficClass\LogIngestKey;
use App\Entities\TrafficClass\LogIngestLimit;
use App\Features\TrafficClassification\ReceiveLogBatch\ReceiveLogBatch;
use App\Integrations\TrafficLogs\FileLogIngestKeyStore;
use App\Integrations\TrafficRanges\FileRangeStore;
use App\Tests\Support\TestLogRequestRules;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ReceiveLogBatchTest extends TestCase
{
    private string $projectDir;
    private FileLogIngestKeyStore $keys;
    private LogIngestKey $key;
    private string $secret;
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-recv-log-'.bin2hex(random_bytes(5));
        mkdir($this->projectDir.'/config/secrets', 0700, true);
        $this->now = new \DateTimeImmutable('2026-12-24T10:30:00Z');
        $this->keys = new FileLogIngestKeyStore($this->projectDir);
        $created = $this->keys->create('site-a', 'Test sender', $this->now, $this->now->modify('+1 day'));
        $this->key = $created['key'];
        $this->secret = $created['secret'];
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testReturns404WhenFeatureFlagIsOff(): void
    {
        $feature = $this->feature($this->memoryStore(), false, null);
        $response = $feature->receive($this->secret, '', '', '', $this->now);

        self::assertSame(404, $response->status);
    }

    public function testRejectsWrongExpiredAndOtherSiteKeys(): void
    {
        $feature = $this->feature($this->memoryStore(), true, null);

        self::assertSame(401, $feature->receive('', '', '', '', $this->now)->status);
        self::assertSame(401, $feature->receive('agglog_00000000_'.str_repeat('a', 43), '', '', '', $this->now)->status);
        self::assertSame(401, $feature->receive($this->secret, '', '', '', $this->now->modify('+2 days'))->status);
        self::assertSame(403, $feature->receive($this->secret, '', '', 'site-b', $this->now)->status);
    }

    public function testRejectsStrictProfileWebsite(): void
    {
        $feature = $this->feature($this->memoryStore(), true, 'Strict profile refuses logs.');
        $response = $feature->receive($this->secret, '', '', '', $this->now);

        self::assertSame(403, $response->status);
    }

    public function testAcceptsGzippedBatchSkipsBadLinesAndDeduplicatesRetry(): void
    {
        $store = $this->memoryStore();
        $feature = $this->feature($store, true, null);
        $payload = implode("\n", [
            json_encode([
                'ClientIP' => '198.51.100.1',
                'ClientRequestMethod' => 'GET',
                'ClientRequestURI' => '/docs?ref=x',
                'ClientRequestUserAgent' => 'GPTBot/1.1',
                'EdgeResponseStatus' => 200,
                'EdgeStartTimestamp' => '2026-12-24T10:15:00Z',
            ], JSON_THROW_ON_ERROR),
            'not valid json or clf',
            json_encode([
                'ClientIP' => '198.51.100.2',
                'ClientRequestMethod' => 'GET',
                'ClientRequestURI' => '/home',
                'ClientRequestUserAgent' => 'Mozilla/5.0 Chrome/120.0',
                'EdgeResponseStatus' => 200,
                'EdgeStartTimestamp' => '2026-12-24T10:20:00Z',
            ], JSON_THROW_ON_ERROR),
        ]);
        $gzipped = (string) gzencode($payload);

        $first = $feature->receive($this->secret, $gzipped, 'gzip', 'site-a', $this->now);
        self::assertSame(200, $first->status);
        self::assertFalse($first->body['duplicate']);
        self::assertSame(1, $first->body['malformed_lines']);
        self::assertSame(1, $first->body['human_requests']);
        self::assertSame(1, $first->body['events_saved']);
        self::assertCount(1, $store->events);

        $retry = $feature->receive($this->secret, $gzipped, 'gzip', 'site-a', $this->now);
        self::assertSame(200, $retry->status);
        self::assertTrue($retry->body['duplicate']);
        self::assertSame(0, $retry->body['events_saved']);
        self::assertCount(1, $store->events);
    }

    public function testAcceptsCloudflareTestUploadWith200(): void
    {
        $store = $this->memoryStore();
        $feature = $this->feature($store, true, null);
        $response = $feature->receive($this->secret, '{"content":"test"}', '', '', $this->now);

        self::assertSame(200, $response->status);
        self::assertSame(0, $response->body['events_saved']);
    }

    public function testRejectsOversizedMalformedGzipAndUnsupportedEncoding(): void
    {
        $feature = $this->feature($this->memoryStore(), true, null);

        $oversized = str_repeat('a', ReceiveLogBatch::MAX_COMPRESSED_BYTES + 1);
        self::assertSame(413, $feature->receive($this->secret, $oversized, '', '', $this->now)->status);
        self::assertSame(400, $feature->receive($this->secret, 'not-gzip', 'gzip', '', $this->now)->status);
        self::assertSame(415, $feature->receive($this->secret, 'hi', 'br', '', $this->now)->status);

        $bomb = (string) gzencode(str_repeat('x', ReceiveLogBatch::MAX_DECOMPRESSED_BYTES + 1024));
        self::assertSame(413, $feature->receive($this->secret, $bomb, 'gzip', '', $this->now)->status);
    }

    public function testAKeyOverItsLimitIsToldWhenToRetryAndSavesNothing(): void
    {
        $limit = $this->createMock(LogIngestLimit::class);
        $limit->expects(self::once())->method('secondsToWait')
            ->with($this->keys->authenticate($this->secret, $this->now)?->id)
            ->willReturn(42);
        $store = $this->createMock(LogBatchStore::class);
        $store->expects(self::never())->method('saveBatch');
        $feature = $this->feature($store, true, null, $limit);

        // Only a valid key is counted.
        self::assertSame(401, $feature->receive('agglog_no', 'x', '', '', $this->now)->status);
        $response = $feature->receive($this->secret, 'x', '', '', $this->now);
        self::assertSame(429, $response->status);
        self::assertSame(['Retry-After' => '42'], $response->headers);
    }

    private function feature(
        LogBatchStore $store,
        bool $enabled,
        ?string $rejection,
        ?LogIngestLimit $limit = null,
    ): ReceiveLogBatch {
        $bots = new class implements BotUserAgents {
            public function isBot(string $userAgent): bool
            {
                return false;
            }
        };
        $access = new class($enabled, $rejection) implements LogIngestionAccess {
            public function __construct(
                private readonly bool $enabled,
                private readonly ?string $rejection,
            ) {
            }

            public function isFeatureEnabled(): bool
            {
                return $this->enabled;
            }

            public function isRegistered(string $websiteToken): bool
            {
                return true;
            }

            public function rejectionReason(string $websiteToken): ?string
            {
                return $this->rejection;
            }
        };

        return new ReceiveLogBatch(
            new FileRangeStore($this->projectDir.'/ranges'),
            $bots,
            $store,
            $this->keys,
            $access,
            new TestLogRequestRules(),
            $limit ?? $this->createStub(LogIngestLimit::class),
        );
    }

    private function memoryStore(): LogBatchStore
    {
        return new class implements LogBatchStore {
            /** @var array<string, true> */
            public array $seen = [];
            /** @var list<LogEventRecord> */
            public array $events = [];

            public function fingerprint(string $websiteToken, string $rawBatch): string
            {
                return hash('sha256', $websiteToken."\0".$rawBatch);
            }

            public function saveBatch(
                string $websiteToken,
                string $fingerprint,
                array $events,
                \DateTimeImmutable $now,
            ): bool {
                if (isset($this->seen[$fingerprint])) {
                    return false;
                }
                $this->seen[$fingerprint] = true;
                array_push($this->events, ...$events);

                return true;
            }

            public function retentionDays(): int
            {
                return 90;
            }
        };
    }
}
