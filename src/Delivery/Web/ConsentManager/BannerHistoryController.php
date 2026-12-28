<?php

declare(strict_types=1);

namespace App\Delivery\Web\ConsentManager;

use App\EventSubscriber\DashboardSecurityHeadersSubscriber;
use App\Features\ConsentManager\ShowPastBanner\BannerPage;
use App\Features\ConsentManager\ShowPastBanner\ShowPastBanner;
use App\Security\Access\DashboardAccessVoter;
use App\Security\Access\WebsiteAccess;
use App\Service\AggregateConfigLoader;
use App\Service\SiteScriptConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Twig\Environment;

/**
 * "Past banners": the consent banners a website's visitors were served, by
 * date, and each one shown again. Both pages only read. app:consent:history
 * does the same from the command line.
 */
final class BannerHistoryController
{
    public function __construct(
        private readonly AggregateConfigLoader $config,
        private readonly AuthorizationCheckerInterface $authorization,
        private readonly WebsiteAccess $access,
        private readonly SiteScriptConfig $sites,
        private readonly ShowPastBanner $past,
        private readonly Environment $twig,
    ) {
    }

    #[Route(
        '/dashboard/consent-manager/history',
        name: 'app_consent_banner_history',
        methods: ['GET'],
    )]
    public function index(Request $request): Response
    {
        $this->denyUnlessPermitted($request);
        $websites = $this->access->filter($this->sites->sites());
        $query = $request->query->all();
        $siteId = $query['site'] ?? $websites[0]['id'] ?? '';
        $known = array_column($websites, 'name', 'id');
        if ($siteId !== '' && (!is_string($siteId) || !isset($known[$siteId]))) {
            throw new NotFoundHttpException('Choose a website you can use.');
        }
        $on = is_string($query['on'] ?? null) ? $query['on'] : '';
        $day = self::day($on);
        $all = $siteId === '' ? [] : $this->past->periods($siteId);

        return self::private(new Response($this->twig->render('consent_manager/history.html.twig', [
            'sites' => $websites,
            'selected_site' => $siteId,
            'site_name' => $known[$siteId] ?? '',
            'on' => $on,
            'invalid_day' => $on !== '' && $day === null,
            'started' => $all === [] ? null : min(array_column($all, 'from')),
            'periods' => $day === null ? $all : $this->past->periods($siteId, $day),
        ])));
    }

    /** The banner itself, in a page of its own that the browser keeps apart from the dashboard. */
    #[Route(
        '/dashboard/consent-manager/history/{siteId}/{id}',
        name: 'app_consent_banner_history_show',
        requirements: ['siteId' => '[a-f0-9]{24}', 'id' => '[1-9][0-9]{0,17}'],
        methods: ['GET'],
    )]
    public function show(Request $request, string $siteId, string $id): Response
    {
        $this->denyUnlessPermitted($request);
        $period = $this->access->allowsSiteId($siteId)
            ? $this->past->period($siteId, (int) $id)
            : null;
        if ($period === null) {
            throw new NotFoundHttpException('This website has no banner with that ID.');
        }
        DashboardSecurityHeadersSubscriber::sandbox($request, BannerPage::CONTENT_POLICY);
        $response = new Response($this->past->page($period), headers: [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
        if ($request->query->has('download')) {
            $response->headers->set('Content-Disposition', sprintf(
                'attachment; filename="consent-banner-%d-%s.html"',
                $period->id,
                $period->from->format('Y-m-d'),
            ));
        }

        return self::private($response);
    }

    private function denyUnlessPermitted(Request $request): void
    {
        if (!$this->config->isDashboardEnabled()) {
            throw new NotFoundHttpException('Dashboard is disabled.');
        }
        if (!$this->authorization->isGranted(DashboardAccessVoter::ROUTE, $request)) {
            throw new AccessDeniedException(
                'You do not have access to this page. Ask an administrator if you need it.',
            );
        }
    }

    private static function day(string $value): ?\DateTimeImmutable
    {
        $day = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return $day !== false && $day->format('Y-m-d') === $value ? $day : null;
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
