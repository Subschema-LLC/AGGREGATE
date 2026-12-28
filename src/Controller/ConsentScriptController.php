<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entities\ConsentManager\TrackerCheckScripts;
use App\Service\BrowserScriptCache;
use App\Service\DropInScripts;
use App\Service\SiteScriptConfig;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ConsentScriptController
{
    public function __construct(private readonly DropInScripts $scripts, private readonly ?SiteScriptConfig $sites = null, private readonly ?TrackerCheckScripts $trackerCheck = null)
    {
    }

    #[Route('/consent-manager.js', name: 'consent_script', methods: ['GET'])]
    #[Route('/cmp-lite/sites/{siteId}/consent.js', name: 'site_consent_script', requirements: ['siteId' => '[a-f0-9]{24}'], methods: ['GET'])]
    public function __invoke(Request $request, ?string $siteId = null): Response
    {
        if ($siteId !== null) {
            try {
                $this->sites?->site($siteId) ?? throw new \InvalidArgumentException();
            } catch (\InvalidArgumentException) {
                return new Response('/* Website script instance not found. */', 404, ['Content-Type' => 'application/javascript', 'Cache-Control' => 'no-store']);
            }
        }
        try {
            $query = $request->query->all();
            $minified = ($query['min'] ?? null) === '1';
            // The tracker check shares the banner's address, so a web server that
            // passes that address on needs no new rule for it.
            if ($siteId !== null && ($query['tracker_check'] ?? null) === '1') {
                $check = $this->trackerCheck?->forWebsite($siteId, $minified);
                if ($check === null) {
                    return new Response('/* The tracker check is off for this website. */', 404, ['Content-Type' => 'application/javascript', 'Cache-Control' => 'no-store']);
                }
                $script = ['content' => $check, 'variant' => 'tracker-check'];
            } else {
                $script = $this->scripts->consentScript($minified, $siteId);
            }
        } catch (\Throwable) {
            return new Response('/* Consent script unavailable; consent remains denied. */', Response::HTTP_SERVICE_UNAVAILABLE, [
                'Content-Type' => 'application/javascript; charset=UTF-8', 'Cache-Control' => 'no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return BrowserScriptCache::apply(new Response($script['content'], headers: [
            'Content-Type' => 'application/javascript; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'X-Aggregate-Script' => $script['variant'],
        ]), $request);
    }
}
