<?php

declare(strict_types=1);

namespace App\Delivery\Web\ConsentManager;

use App\Features\ConsentManager\RecordServedBanner\RecordServedBanner;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * After a consent banner was sent to a visitor's browser, has a dated copy kept
 * when it is a new version. It runs after the response, so a visitor never
 * waits for it and a database that is down never holds back a banner.
 *
 * The database is asked only about a script this server has not served since
 * the last new version: the entity tags of those it has are kept in the
 * application cache for an hour. Nothing about the visitor or the request is
 * read or kept.
 */
final class ServedBannerSubscriber implements EventSubscriberInterface
{
    private const BANNERS = [
        'site_consent_script' => 'builtin',
        'standalone_consent_script' => 'standalone',
    ];
    /** The X-Aggregate-Script values of a banner, in contrast to anything else at its address. */
    private const VARIANTS = ['source', 'compact', 'minified'];
    private const KNOWN_FOR = 3600;
    /** After a failure, seconds until the next attempt. */
    private const RETRY_AFTER = 60;
    private const MAX_TAGS = 8;

    /**
     * Closures, because this runs at the end of every request and only a
     * banner needs them.
     *
     * @param \Closure(): RecordServedBanner     $recorder
     * @param \Closure(): CacheItemPoolInterface $cache
     */
    public function __construct(
        #[AutowireServiceClosure(RecordServedBanner::class)]
        private readonly \Closure $recorder,
        #[AutowireServiceClosure('cache.app')]
        private readonly \Closure $cache,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'onTerminate'];
    }

    public function onTerminate(TerminateEvent $event): void
    {
        $attributes = $event->getRequest()->attributes;
        $banner = self::BANNERS[(string) $attributes->get('_route')] ?? null;
        $siteId = $attributes->get('siteId');
        $tag = self::bannerTag($event->getResponse());
        if ($banner === null || !is_string($siteId) || $tag === null) {
            return;
        }
        try {
            $this->record($siteId, $banner, $tag);
        } catch (\Throwable $e) {
            $this->logger->error('The served consent banner could not be checked.', [
                'error_type' => $e::class,
            ]);
        }
    }

    private function record(string $siteId, string $banner, string $tag): void
    {
        $cache = ($this->cache)();
        $item = $cache->getItem('consent_banner_served.'.$banner.'.'.$siteId);
        $known = $item->isHit() && is_array($item->get()) ? $item->get() : [];
        if (in_array($tag, $known, true)) {
            return;
        }
        try {
            $now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
            // A new version makes every tag before it unknown again, so a
            // banner that returns to an earlier version is noticed too.
            $known = ($this->recorder)()->record($siteId, $banner, $now) ? [] : $known;
            $item->expiresAfter(self::KNOWN_FOR);
        } catch (\Throwable $e) {
            $this->logger->error(
                'A served consent banner could not be added to the banner history. '
                    .'It is tried again after a minute.',
                ['site' => $siteId, 'banner' => $banner, 'error_type' => $e::class],
            );
            $item->expiresAfter(self::RETRY_AFTER);
        }
        $cache->save($item->set(array_slice([...$known, $tag], -self::MAX_TAGS)));
    }

    /** The entity tag when the response is a banner's script, new or confirmed with a 304. */
    private static function bannerTag(Response $response): ?string
    {
        $served = in_array($response->getStatusCode(), [200, 304], true)
            && in_array($response->headers->get('X-Aggregate-Script'), self::VARIANTS, true);

        return $served ? $response->getEtag() : null;
    }
}
