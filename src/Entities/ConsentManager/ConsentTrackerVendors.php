<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The tracker vendors a consent_manager.trackers row can name by ID. Generated
 * from micro-consent-dropins/vendors.json, which CHECK by Subschema shares, by
 * scripts/sync-check-vendors.cjs. Edit vendors.json, not this file.
 */
final class ConsentTrackerVendors
{
    /** @var array<string, array{name: string, category: string, url: string}> */
    public const VENDORS = [
        'google-tag-manager' => [
            'name' => 'Google Tag Manager',
            'category' => 'necessary',
            'url' => 'https://policies.google.com/privacy',
        ],
        'google-analytics' => [
            'name' => 'Google Analytics',
            'category' => 'analytics',
            'url' => 'https://policies.google.com/technologies/cookies',
        ],
        'google-ads' => [
            'name' => 'Google Ads',
            'category' => 'marketing',
            'url' => 'https://policies.google.com/technologies/cookies',
        ],
        'youtube' => [
            'name' => 'YouTube embedded videos',
            'category' => 'marketing',
            'url' => 'https://policies.google.com/technologies/cookies',
        ],
        'meta-pixel' => [
            'name' => 'Meta Pixel',
            'category' => 'marketing',
            'url' => 'https://www.facebook.com/privacy/policies/cookies/',
        ],
        'linkedin-insight-tag' => [
            'name' => 'LinkedIn Insight Tag',
            'category' => 'marketing',
            'url' => 'https://www.linkedin.com/legal/cookie-policy',
        ],
        'microsoft-clarity' => [
            'name' => 'Microsoft Clarity',
            'category' => 'analytics',
            'url' => 'https://learn.microsoft.com/en-us/clarity/setup-and-installation/clari'
                .'ty-cookies',
        ],
        'microsoft-advertising' => [
            'name' => 'Microsoft Advertising (UET tag)',
            'category' => 'marketing',
            'url' => 'https://www.microsoft.com/en-us/privacy/privacystatement#maincookiessi'
                .'milartechnologiesmodule',
        ],
        'hubspot' => [
            'name' => 'HubSpot tracking code',
            'category' => 'analytics',
            'url' => 'https://knowledge.hubspot.com/privacy-and-consent/what-cookies-does-hu'
                .'bspot-set-in-a-visitor-s-browser',
        ],
        'tiktok-pixel' => [
            'name' => 'TikTok Pixel',
            'category' => 'marketing',
            'url' => 'https://www.tiktok.com/legal/page/global/tiktok-website-cookies-policy/en',
        ],
        'pinterest-tag' => [
            'name' => 'Pinterest Tag',
            'category' => 'marketing',
            'url' => 'https://policy.pinterest.com/en/cookies',
        ],
        'snap-pixel' => [
            'name' => 'Snap Pixel',
            'category' => 'marketing',
            'url' => 'https://www.snap.com/privacy/cookie-information',
        ],
        'x-pixel' => [
            'name' => 'X Pixel',
            'category' => 'marketing',
            'url' => 'https://help.x.com/en/rules-and-policies/x-cookies',
        ],
    ];
}
