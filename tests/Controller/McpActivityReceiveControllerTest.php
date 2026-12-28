<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Delivery\Api\McpActivityReceiveController;
use App\Entities\McpActivity\ActivityAccess;
use App\Entities\McpActivity\ActivityStore;
use App\Features\McpActivity\ReceiveActivity\ReceiveActivity;
use App\Integrations\McpActivity\FrameworkActivityLimit;
use App\Integrations\TrafficLogs\FileIngestKeyStore;
use App\Tests\Support\TestLogRequestRules;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class McpActivityReceiveControllerTest extends TestCase
{
    private const LINE = '{"kind":"tool_call","name":"marker-word","outcome":"ok"}';

    private string $projectDir;
    private FileIngestKeyStore $keys;
    private string $secret;
    private InMemoryStorage $limits;
    private string $logged = '';

    protected function setUp(): void
    {
        $this->projectDir = sys_get_temp_dir().'/aggregate-activity-ctrl-'.bin2hex(random_bytes(5));
        $this->limits = new InMemoryStorage();
        $this->keys = new FileIngestKeyStore($this->projectDir, 'config/secrets/mcp-activity-keys.yaml', 'aggactivity_');
        $this->secret = $this->keys->create('site-a', 'Server', new \DateTimeImmutable())['secret'];
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->projectDir);
    }

    public function testTakesTheKeyFromTheAuthorizationHeaderOnly(): void
    {
        self::assertSame(200, $this->send('Bearer '.$this->secret)->getStatusCode());
        self::assertSame(200, $this->send('bearer  '.$this->secret)->getStatusCode());
        foreach (['', $this->secret, 'Basic '.$this->secret, 'Bearer'] as $header) {
            self::assertSame(401, $this->send($header)->getStatusCode(), $header);
        }
    }

    public function testRefusesATooLongBodyByItsDeclaredLength(): void
    {
        $response = $this->send('Bearer '.$this->secret, ['CONTENT_LENGTH' => (string) (ReceiveActivity::MAX_BYTES + 1)]);

        self::assertSame(413, $response->getStatusCode());
    }

    public function testLimitsEachKeyOnItsOwn(): void
    {
        $other = $this->keys->create('site-b', 'Other', new \DateTimeImmutable())['secret'];
        for ($i = 0; $i < 3; ++$i) {
            self::assertSame(200, $this->send('Bearer '.$this->secret)->getStatusCode());
        }
        $limited = $this->send('Bearer '.$this->secret);
        self::assertSame(429, $limited->getStatusCode());
        self::assertGreaterThan(0, (int) $limited->headers->get('Retry-After'));
        self::assertSame(200, $this->send('Bearer '.$other)->getStatusCode());
    }

    public function testAFailedSaveAnswers500AndNeitherAnswersNorLogsWhatWasSent(): void
    {
        $response = $this->send('Bearer '.$this->secret, failSave: true);

        self::assertSame(500, $response->getStatusCode());
        self::assertNotSame('', $this->logged);
        foreach ([$this->secret, 'marker-word'] as $private) {
            self::assertStringNotContainsString($private, $response->getContent().$this->logged);
        }
    }

    public function testIsNotFoundWhileTheFeatureIsOff(): void
    {
        self::assertSame(404, $this->send('Bearer '.$this->secret, enabled: false)->getStatusCode());
    }

    /** @param array<string, string> $server */
    private function send(string $authorization, array $server = [], bool $enabled = true, bool $failSave = false): Response
    {
        $access = $this->createStub(ActivityAccess::class);
        $access->method('isFeatureEnabled')->willReturn($enabled);
        $access->method('rejectionReason')->willReturn(null);
        $store = $this->createStub(ActivityStore::class);
        if ($failSave) {
            $store->method('saveBatch')->willThrowException(new \RuntimeException('near "marker-word"'));
        } else {
            $store->method('saveBatch')->willReturn(true);
        }
        $logger = new class($this->logged) extends AbstractLogger {
            public function __construct(private string &$logged)
            {
            }

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->logged .= $message.json_encode($context);
            }
        };
        $limit = new FrameworkActivityLimit(new RateLimiterFactory(
            ['id' => 'activity', 'policy' => 'fixed_window', 'limit' => 3, 'interval' => '1 minute'],
            $this->limits,
        ));
        $controller = new McpActivityReceiveController(
            new ReceiveActivity($this->keys, $access, $limit, new TestLogRequestRules(), $store),
            $logger,
        );

        return $controller(Request::create('/api/mcp/receive', 'POST', server: $server + [
            'HTTP_AUTHORIZATION' => $authorization,
            'HTTP_X_AGGREGATE_BATCH_ID' => bin2hex(random_bytes(16)),
        ], content: self::LINE));
    }
}
