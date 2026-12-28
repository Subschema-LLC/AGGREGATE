<?php

declare(strict_types=1);

namespace App\Tests\Features\McpActivity;

use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\ActivityLimit;
use App\Features\McpActivity\ReceiveActivity\ActivityResponse;
use App\Features\McpActivity\ReceiveActivity\ReceiveActivity;
use App\Integrations\TrafficLogs\FileIngestKeyStore;
use App\Tests\Support\ActivityDatabase;
use App\Tests\Support\TestLogRequestRules;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class ReceiveActivityTest extends TestCase
{
    private const FILE = 'config/secrets/mcp-activity-keys.yaml';
    private const BATCH = '163ce33a-1c28-43ba-8deb-f560dac2855b';
    private const LINE = '{"kind":"tool_call","name":"search","app":"claude","outcome":"ok"}';

    private string $projectDir;
    private FileIngestKeyStore $keys;
    private ActivityDatabase $database;
    private \DateTimeImmutable $now;
    private string $secret;
    private string $keyId;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-mcp-activity-'.bin2hex(random_bytes(5));
        $this->now = new \DateTimeImmutable('2026-12-28T10:41:17Z');
        $this->keys = new FileIngestKeyStore($this->projectDir, self::FILE, 'aggactivity_');
        $created = $this->keys->create('site-a', 'Docs server', $this->now, $this->now->modify('+1 day'));
        $this->secret = $created['secret'];
        $this->keyId = $created['key']->id;
        $this->database = new ActivityDatabase();
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testStoresAnonymousRowsWithNothingButWhatIsAllowed(): void
    {
        $response = $this->send(implode("\n", [
            '{"kind":"content_read","page":"/account/ann@example.com?q=1","app":"Claude Desktop 9","outcome":"ok"}',
            self::LINE,
        ]));

        self::assertSame(200, $response->status);
        self::assertSame(2, $response->body['stored']);
        $rows = $this->database->connection->fetchAllAssociative('SELECT * FROM events ORDER BY id');
        self::assertSame([
            'website_token' => 'site-a', 'event_name' => 'mcp_content_read', 'url' => '/account/_redacted',
            'referrer' => 'unknown', 'generalized_user_agent' => null, 'privacy_mode' => 'anonymous',
            'tracking_source' => 'mcp', 'device_class' => 'bot', 'viewport_bucket' => 'unknown', 'geo_area' => null,
            'screen_width' => null, 'visitor_id' => null, 'session_id' => null, 'consent_state' => null,
            'custom_data' => '{"mcp_app":"claude","mcp_outcome":"ok"}', 'goal_event' => null,
            'created_at' => '2026-12-28 10:00:00', 'archived_at' => null,
        ], array_diff_key($rows[0], ['id' => true]));
        self::assertSame('/mcp/tools/search', $rows[1]['url']);
        self::assertStringNotContainsString('ann@example.com', $this->database->dump());
        self::assertStringNotContainsString('10:41', $this->database->dump(), 'No exact time');
    }

    public function testABatchSentAgainCountsOnceAndTwoAlikeBatchesCountTwice(): void
    {
        self::assertFalse($this->send(self::LINE)->body['duplicate']);
        $again = $this->send(self::LINE);
        self::assertSame(200, $again->status);
        self::assertTrue($again->body['duplicate']);
        self::assertSame(0, $again->body['stored']);

        $alike = $this->send(self::LINE, batch: 'another-batch-id-of-its-own');
        self::assertFalse($alike->body['duplicate']);
        self::assertSame(2, (int) $this->database->connection->fetchOne('SELECT COUNT(*) FROM events'));
    }

    public function testInputsUnknownNamesAndExcludedPathsAreSkippedCountedAndNeverRepeated(): void
    {
        $response = $this->send(implode("\n", [
            '{"kind":"tool_call","name":"search","outcome":"ok","arguments":{"q":"marker-word"}}',
            '{"kind":"tool_call","name":"marker-word is my name","outcome":"ok"}',
            '{"kind":"content_read","page":"/private","outcome":"ok"}',
            self::LINE,
        ]));

        self::assertSame([
            'status' => 'ok', 'duplicate' => false, 'lines' => 4, 'stored' => 1,
            'skipped_malformed' => 1, 'skipped_unknown_field' => 1, 'skipped_excluded' => 1,
        ], $response->body);
        self::assertStringNotContainsString('marker-word', $this->database->dump());
    }

    public function testAWrongExpiredOrForeignKeyIsRefused(): void
    {
        $logs = new FileIngestKeyStore($this->projectDir);
        $logKey = $logs->create('site-a', 'Logs', $this->now)['secret'];

        self::assertSame(401, $this->send(self::LINE, secret: '')->status);
        self::assertSame(401, $this->send(self::LINE, secret: 'aggactivity_00000000_'.str_repeat('a', 43))->status);
        self::assertSame(401, $this->send(self::LINE, secret: $logKey)->status);
        $this->now = $this->now->modify('+2 days');
        self::assertSame(401, $this->send(self::LINE)->status);
        self::assertSame(0, (int) $this->database->connection->fetchOne('SELECT COUNT(*) FROM events'));
    }

    public function testAnswersEachUnusableRequestWithItsOwnStatus(): void
    {
        self::assertSame(404, $this->send(self::LINE, enabled: false)->status);
        self::assertSame(400, $this->send(self::LINE, batch: '')->status);
        self::assertSame(400, $this->send(self::LINE, batch: 'too-short')->status);
        self::assertSame(400, $this->send(" \n\n")->status);
        self::assertSame(413, $this->send(str_repeat('a', ReceiveActivity::MAX_BYTES + 1))->status);
        self::assertSame(415, $this->send((string) gzencode(self::LINE), encoding: 'gzip')->status);
        $refused = $this->send(self::LINE, rejection: 'Strict.');
        self::assertSame([403, ['error' => 'Strict.']], [$refused->status, $refused->body]);
        self::assertSame(0, (int) $this->database->connection->fetchOne('SELECT COUNT(*) FROM processing_tasks'));
    }

    public function testAKeyOverItsLimitIsToldWhenToSendAgain(): void
    {
        $limited = $this->send(self::LINE, wait: 42);

        self::assertSame(429, $limited->status);
        self::assertSame(['Retry-After' => '42'], $limited->headers);
    }

    public function testRemembersTheHourEachKeyLastSent(): void
    {
        self::assertSame([], $this->database->store->lastReceived());
        $this->send(self::LINE);
        $this->now = $this->now->modify('+3 hours');
        $this->send('{"kind":"nonsense"}', batch: 'a-later-batch-id');

        $last = $this->database->store->lastReceived();
        self::assertSame([$this->keyId], array_map('strval', array_keys($last)));
        self::assertSame('2026-12-28T13:00:00+00:00', $last[$this->keyId]->format(\DateTimeInterface::ATOM));
    }

    private function send(
        string $body,
        ?string $secret = null,
        string $batch = self::BATCH,
        string $encoding = '',
        bool $enabled = true,
        ?string $rejection = null,
        int $wait = 0,
    ): ActivityResponse {
        $access = $this->createStub(ActivityAccess::class);
        $access->method('isFeatureEnabled')->willReturn($enabled);
        $access->method('rejectionReason')->willReturn($rejection);
        $limit = $this->createStub(ActivityLimit::class);
        $limit->method('secondsToWait')->willReturn($wait);

        return (new ReceiveActivity(
            $this->keys,
            $access,
            $limit,
            new TestLogRequestRules(['/private']),
            $this->database->store,
        ))->receive($secret ?? $this->secret, $batch, $body, $encoding, $this->now);
    }
}
