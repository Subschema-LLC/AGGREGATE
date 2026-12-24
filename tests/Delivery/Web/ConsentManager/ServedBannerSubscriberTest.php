<?php

declare(strict_types=1);

namespace App\Tests\Delivery\Web\ConsentManager;

use App\Delivery\Web\ConsentManager\ServedBannerSubscriber;
use App\Entities\ConsentBanner\BannerVersion;
use App\Entities\ConsentBanner\HostedBanner;
use App\Entities\ConsentBanner\ServedBanners;
use App\Features\ConsentManager\RecordServedBanner\RecordServedBanner;
use App\Service\BrowserScriptCache;
use App\Tests\Support\MemoryBannerHistory;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

final class ServedBannerSubscriberTest extends TestCase
{
    private MemoryBannerHistory $history;
    private ArrayAdapter $cache;
    private int $checks = 0;
    private string $title = 'First';

    protected function setUp(): void
    {
        $this->history = new MemoryBannerHistory();
        $this->cache = new ArrayAdapter();
    }

    public function testAChangeIsKeptOnceAndAReturnToAnEarlierBannerIsNoticed(): void
    {
        $this->serve('First');
        $this->serve('First');
        $this->serve('First', ifNoneMatch: true);
        self::assertSame(1, $this->checks, 'a script this server knows is not checked again');

        $this->serve('First', variant: 'minified');
        self::assertSame(2, $this->checks, 'the minified script is checked once');
        self::assertCount(1, $this->history->added, 'and is the same version');

        $this->serve('Second');
        $this->serve('First');
        self::assertCount(3, $this->history->added);
    }

    public function testARepeatVisitThatOnlyConfirmsTheScriptCounts(): void
    {
        $this->serve('First', ifNoneMatch: true);

        self::assertCount(1, $this->history->added);
    }

    public function testNothingElseAtTheAddressOrOnTheSiteIsRecorded(): void
    {
        $this->serve('First', route: 'app_receive');
        $this->serve('First', route: 'consent_script');
        $this->serve('First', variant: 'tracker-check');
        $this->serve('First', status: 503);

        self::assertSame(0, $this->checks);
    }

    public function testAFailureIsNotRetriedOnEveryRequest(): void
    {
        $this->history->failure = new \RuntimeException('The database is down.');
        $this->serve('First');
        $this->serve('First');
        self::assertSame(1, $this->checks);

        $this->history->failure = null;
        $this->cache->clear();
        $this->serve('First');
        self::assertCount(1, $this->history->added, 'added once the wait is over');
    }

    private function serve(string $title, string $route = 'site_consent_script', string $variant = 'source', int $status = 200, bool $ifNoneMatch = false): void
    {
        $this->title = $title;
        $request = new Request(attributes: ['_route' => $route, 'siteId' => str_repeat('a', 24)]);
        if ($ifNoneMatch) {
            $request->headers->set('If-None-Match', '"'.substr(hash('sha256', $title.$variant), 0, 32).'"');
        }
        $response = BrowserScriptCache::apply(new Response($title.$variant, $status, ['X-Aggregate-Script' => $variant]), $request);
        self::assertSame($ifNoneMatch ? 304 : $status, $response->getStatusCode());
        $served = new class(fn (): BannerVersion => $this->current()) implements ServedBanners {
            public function __construct(private readonly \Closure $current)
            {
            }

            public function current(string $siteId, HostedBanner $banner): BannerVersion
            {
                return ($this->current)();
            }
        };
        $subscriber = new ServedBannerSubscriber(
            fn (): RecordServedBanner => new RecordServedBanner($served, $this->history),
            fn (): ArrayAdapter => $this->cache,
            new NullLogger(),
        );
        $subscriber->onTerminate(new TerminateEvent($this->createStub(HttpKernelInterface::class), $request, $response));
    }

    private function current(): BannerVersion
    {
        ++$this->checks;

        return MemoryBannerHistory::banner($this->title);
    }
}
