<?php

declare(strict_types=1);

namespace App\Entities\ConsentBanner;

/**
 * Takes the privacy request form's service keys out of a banner's settings
 * before a copy is kept: GRANT's site key and the Formspree form ID. Each is
 * replaced with a value of the same shape that belongs to nobody, so a kept
 * banner still opens and still shows its form. Changing only a key is
 * therefore not a change to what visitors see.
 */
final class RequestFormKeys
{
    public const SITE_KEY = 'gsk_0000000000000000000000000000000000000000';
    public const FORM_URL = 'https://formspree.io/f/notkept';

    /**
     * @param array<string, mixed> $settings as the browser gets them
     * @return array<string, mixed>
     */
    public static function remove(array $settings): array
    {
        $form = $settings['privacyRequests'] ?? null;
        if (is_array($form)) {
            if (isset($form['siteKey'])) {
                $form['siteKey'] = self::SITE_KEY;
            }
            if (($form['provider'] ?? null) === 'formspree') {
                $form['url'] = self::FORM_URL;
            }
            $settings['privacyRequests'] = $form;
        }
        $terms = $settings['termsAcceptance'] ?? null;
        if (is_array($terms) && isset($terms['grant']['siteKey'])) {
            $terms['grant']['siteKey'] = self::SITE_KEY;
            $settings['termsAcceptance'] = $terms;
        }
        if (($settings['grantSiteKey'] ?? '') !== '') {
            $settings['grantSiteKey'] = self::SITE_KEY;
        }
        if (($settings['formspreeEndpoint'] ?? '') !== '') {
            $settings['formspreeEndpoint'] = self::FORM_URL;
        }

        return $settings;
    }
}
