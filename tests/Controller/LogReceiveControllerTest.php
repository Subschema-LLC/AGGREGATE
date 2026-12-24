<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Delivery\Api\LogReceiveController;
use App\Entities\TrafficClass\BotUserAgents;
use App\Entities\TrafficClass\LogBatchStore;
use App\Entities\TrafficClass\LogIngestionAccess;
use App\Features\TrafficClassification\ReceiveLogBatch\ReceiveLogBatch;
use App\Integrations\TrafficLogs\FileLogIngestKeyStore;
use App\Integrations\TrafficLogs\FrameworkLogIngestLimit;
use App\Integrations\TrafficRanges\FileRangeStore;
use App\Tests\Support\TestLogRequestRules;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class LogReceiveControllerTest extends TestCase
{
    private string $projectDir;
    private FileLogIngestKeyStore $keys;
    private string $secret;
    private InMemoryStorage $limits;

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-log-ctrl-'.bin2hex(random_bytes(5));
        mkdir($this->projectDir.'/config/secrets', 0700, true);
        $this->limits = new InMemoryStorage();
        $this->keys = new FileLogIngestKeyStore($this->projectDir);
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->secret = $this->keys->create('site-a', 'Worker', $now, $now->modify('+1 day'))['secret'];
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testSupportsBearerAndCustomHeaderAndReturns413OnContentLength(): void
    {
        $controller = $this->controller(true, false);

        $req = Request::create('/api/logs/receive', 'POST', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->secret,
        ], '{"content":"test"}');
        self::assertSame(200, $controller($req)->getStatusCode());

        $req2 = Request::create('/api/logs/receive', 'POST', [], [], [], [
            'HTTP_X_AGGREGATE_LOG_KEY' => $this->secret,
        ], '{"content":"test"}');
        self::assertSame(200, $controller($req2)->getStatusCode());

        $tooBig = Request::create('/api/logs/receive', 'POST', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->secret,
            'CONTENT_LENGTH' => (string) (ReceiveLogBatch::MAX_COMPRESSED_BYTES + 1),
        ], 'small');
        self::assertSame(413, $controller($tooBig)->getStatusCode());
    }

    public function testLimitsEachKeyOnItsOwn(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $other = $this->keys->create('site-b', 'Other', $now)['secret'];
        $controller = $this->controller(true, false);
        $send = static fn (string $key) => $controller(Request::create(
            '/api/logs/receive',
            'POST',
            server: ['HTTP_AUTHORIZATION' => 'Bearer '.$key],
            content: '{}',
        ));

        self::assertSame([200, 200], [
            $send($this->secret)->getStatusCode(),
            $send($this->secret)->getStatusCode(),
        ]);
        $limited = $send($this->secret);
        self::assertSame(429, $limited->getStatusCode());
        self::assertGreaterThan(0, (int) $limited->headers->get('Retry-After'));
        self::assertSame(200, $send($other)->getStatusCode());
    }

    public function testReturns500WhenSaveFailsWithoutLeakingSecretOrPayload(): void
    {
        $controller = $this->controller(true, true);
        $req = Request::create('/api/logs/receive', 'POST', [], [], [], [
            'HTTP_AUTHORIZATION' => 'Bearer '.$this->secret,
        ], 'secret-payload-line');

        $response = $controller($req);
        self::assertSame(500, $response->getStatusCode());
        $content = (string) $response->getContent();
        self::assertStringNotContainsString($this->secret, $content);
        self::assertStringNotContainsString('secret-payload-line', $content);
    }

    public function testReturns404WhenDisabled(): void
    {
        $controller = $this->controller(false, false);
        $req = Request::create('/api/logs/receive', 'POST', [], [], [], [], '');

        self::assertSame(404, $controller($req)->getStatusCode());
    }

    private function controller(bool $enabled, bool $failSave): LogReceiveController
    {
        $bots = new class implements BotUserAgents {
            public function isBot(string $userAgent): bool
            {
                return false;
            }
        };
        $access = new class($enabled) implements LogIngestionAccess {
            public function __construct(private readonly bool $enabled)
            {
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
                return null;
            }
        };
        $store = new class($failSave) implements LogBatchStore {
            public function __construct(private readonly bool $failSave)
            {
            }

            public function fingerprint(string $websiteToken, string $rawBatch): string
            {
                return hash('sha256', $websiteToken.$rawBatch);
            }

            public function saveBatch(
                string $websiteToken,
                string $fingerprint,
                array $events,
                \DateTimeImmutable $now,
            ): bool {
                if ($this->failSave) {
                    throw new \RuntimeException('DB down');
                }

                return true;
            }

            public function retentionDays(): int
            {
                return 90;
            }
        };

        return new LogReceiveController(
            new ReceiveLogBatch(
                new FileRangeStore($this->projectDir.'/ranges'),
                $bots,
                $store,
                $this->keys,
                $access,
                new TestLogRequestRules(),
                new FrameworkLogIngestLimit(new RateLimiterFactory(
                    ['id' => 'logs', 'policy' => 'fixed_window', 'limit' => 2, 'interval' => '1 minute'],
                    $this->limits,
                )),
            ),
            new NullLogger(),
        );
    }
}
