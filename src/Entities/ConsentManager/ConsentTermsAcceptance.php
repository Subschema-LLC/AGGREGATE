<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The built-in banner's optional terms acceptance (consent_manager.terms_acceptance).
 *
 * A website whose signed-in visitors accepted its terms calls
 * AggregateConsent.recordTermsAcceptance() with the terms version. The banner
 * then allows the categories named here, saves the choice and a receipt in the
 * browser, fires a page event with the receipt for the website to store with
 * the account, and sends Aggregate a terms_accepted event without identifiers.
 * With send_to_grant, it also posts the acceptance to the GRANT install the
 * privacy request form uses, at INTAKE_PATH. Off by default; while off, the
 * browser gets nothing about it. Nothing here decides whether a website's
 * terms are a valid basis for consent: that is for its operator.
 */
final class ConsentTermsAcceptance
{
    public const KEYS = ['enabled', 'categories', 'send_to_grant'];
    public const DEFAULT_CATEGORIES = ['analytics'];
    /** Appended to the GRANT install's address: where an acceptance is posted. */
    public const INTAKE_PATH = '/intake/consent-records';

    /** @return array{enabled: bool, categories?: list<string>, send_to_grant?: bool} */
    public static function validate(mixed $settings, string $path): array
    {
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))
            || array_diff(array_keys($settings), self::KEYS) !== []
        ) {
            throw new \InvalidArgumentException(
                $path.' supports only '.implode(', ', self::KEYS).'.',
            );
        }
        $result = ['enabled' => self::flag($settings, 'enabled', $path)];
        if (array_key_exists('categories', $settings)) {
            $result['categories'] = ConsentCategories::categoryList(
                $settings['categories'],
                $path.'.categories',
            );
        }
        if (array_key_exists('send_to_grant', $settings)) {
            $result['send_to_grant'] = self::flag($settings, 'send_to_grant', $path);
        }

        return $result;
    }

    /**
     * send_to_grant needs the privacy request form on, with GRANT as its
     * provider, since that is the install the acceptance goes to.
     *
     * @param array<string, mixed> $validated
     * @param array<string, mixed> $privacyRequests
     */
    public static function assertGrantAvailable(
        array $validated,
        array $privacyRequests,
        string $path,
    ): void {
        if (($validated['enabled'] ?? false) !== true
            || ($validated['send_to_grant'] ?? false) !== true
        ) {
            return;
        }
        $provider = $privacyRequests['provider'] ?? ConsentPrivacyRequests::DEFAULT_PROVIDER;
        if (($privacyRequests['enabled'] ?? false) !== true || $provider !== 'grant') {
            throw new \InvalidArgumentException(
                $path.'.send_to_grant needs privacy_requests turned on with GRANT as its provider.',
            );
        }
    }

    /**
     * The categories accepting the terms allows, and the GRANT address and key
     * when send_to_grant is on. Nothing while it is off.
     *
     * @param array<string, mixed> $validated
     * @param array<string, mixed> $privacyRequests
     * @return array{categories: list<string>, grant?: array{url: string, siteKey: string}}|null
     */
    public static function toBrowserConfig(array $validated, array $privacyRequests): ?array
    {
        if (($validated['enabled'] ?? false) !== true) {
            return null;
        }
        $browser = ['categories' => $validated['categories'] ?? self::DEFAULT_CATEGORIES];
        if (($validated['send_to_grant'] ?? false) === true
            && isset($privacyRequests['grant_url'], $privacyRequests['site_key'])
        ) {
            $browser['grant'] = [
                'url' => $privacyRequests['grant_url'].self::INTAKE_PATH,
                'siteKey' => $privacyRequests['site_key'],
            ];
        }

        return $browser;
    }

    /** @param array<string, mixed> $settings */
    private static function flag(array $settings, string $key, string $path): bool
    {
        $value = $settings[$key] ?? false;
        if (!is_bool($value)) {
            throw new \InvalidArgumentException($path.'.'.$key.' must be a YAML boolean.');
        }

        return $value;
    }
}
