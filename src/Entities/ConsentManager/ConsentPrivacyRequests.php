<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The built-in banner's optional privacy request form (consent_manager.privacy_requests).
 *
 * The form sends a visitor's request to one provider the operator chooses:
 * - grant (the default): a GRANT by Subschema install, named by its address
 *   and the public site key GRANT issued. The key only lets the origins GRANT
 *   lists submit requests that the requester must confirm by email, so it may
 *   sit in the page.
 * - formspree: a Formspree form, named by its form ID. Formspree is a third
 *   party that receives what the visitor typed and passes it to the operator.
 * Each provider's settings are refused under the other. Off by default; while
 * off, the browser gets nothing and the banner makes no request.
 */
final class ConsentPrivacyRequests
{
    public const KEYS = ['enabled', 'provider', 'grant_url', 'site_key', 'formspree_form', 'kinds'];
    public const PROVIDERS = ['grant', 'formspree'];
    public const DEFAULT_PROVIDER = 'grant';
    /** The settings that belong to each provider; each is required while enabled. */
    public const PROVIDER_KEYS = [
        'grant' => ['grant_url', 'site_key'],
        'formspree' => ['formspree_form'],
    ];
    /** Every request kind the form offers, in default display order. */
    public const KINDS = ['access', 'correct', 'delete', 'opt_out'];

    /**
     * Validates the mapping. Only configured keys are returned, with enabled
     * always present and provider only when it is not the default; grant_url
     * loses trailing slashes.
     *
     * @return array{enabled: bool, provider?: string, grant_url?: string, site_key?: string,
     *     formspree_form?: string, kinds?: list<string>}
     */
    public static function validate(mixed $settings, string $path): array
    {
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))
            || array_diff(array_keys($settings), self::KEYS) !== []
        ) {
            throw new \InvalidArgumentException(
                $path.' supports only '.implode(', ', self::KEYS).'.',
            );
        }
        $enabled = $settings['enabled'] ?? false;
        if (!is_bool($enabled)) {
            throw new \InvalidArgumentException($path.'.enabled must be a YAML boolean.');
        }
        $provider = $settings['provider'] ?? self::DEFAULT_PROVIDER;
        if (!is_string($provider) || !in_array($provider, self::PROVIDERS, true)) {
            throw new \InvalidArgumentException(
                $path.'.provider must be '.implode(' or ', self::PROVIDERS).'.',
            );
        }
        $result = ['enabled' => $enabled];
        if ($provider !== self::DEFAULT_PROVIDER) {
            $result['provider'] = $provider;
        }
        $result += self::providerSettings($settings, $provider, $path);
        if (array_key_exists('kinds', $settings)) {
            $result['kinds'] = self::kinds($settings['kinds'], $path.'.kinds');
        }
        $required = self::PROVIDER_KEYS[$provider];
        if ($enabled && array_diff($required, array_keys($result)) !== []) {
            throw new \InvalidArgumentException(
                $path.' needs '.implode(' and ', $required).' while enabled is true'
                .' with provider '.$provider.'.',
            );
        }

        return $result;
    }

    /**
     * What the banner needs: where to send a request, how, and the kinds.
     * A GRANT form gets the full intake URL and the key; a Formspree form its
     * provider and form URL. Nothing while the form is off.
     *
     * @param array<string, mixed> $validated
     * @return array{provider?: string, url: string, siteKey?: string, kinds: list<string>}|null
     */
    public static function toBrowserConfig(array $validated): ?array
    {
        if (($validated['enabled'] ?? false) !== true) {
            return null;
        }
        $kinds = $validated['kinds'] ?? self::KINDS;
        if (($validated['provider'] ?? self::DEFAULT_PROVIDER) === 'formspree') {
            return [
                'provider' => 'formspree',
                'url' => ConsentFormspreeForm::url($validated['formspree_form']),
                'kinds' => $kinds,
            ];
        }

        return [
            'url' => ConsentGrantIntake::url($validated['grant_url']),
            'siteKey' => $validated['site_key'],
            'kinds' => $kinds,
        ];
    }

    /**
     * The configured provider settings, empty ones left out. A nonempty setting
     * of the other provider is refused, so a file never says two things.
     *
     * @param array<string, mixed> $settings
     * @return array<string, string>
     */
    private static function providerSettings(array $settings, string $provider, string $path): array
    {
        $values = [
            'grant_url' => ConsentGrantIntake::grantUrl(
                $settings['grant_url'] ?? '',
                $path.'.grant_url',
            ),
            'site_key' => ConsentGrantIntake::siteKey(
                $settings['site_key'] ?? '',
                $path.'.site_key',
            ),
            'formspree_form' => ConsentFormspreeForm::formId(
                $settings['formspree_form'] ?? '',
                $path.'.formspree_form',
            ),
        ];
        foreach (self::PROVIDER_KEYS as $owner => $keys) {
            foreach ($keys as $key) {
                if ($values[$key] !== '' && $owner !== $provider) {
                    throw new \InvalidArgumentException(
                        $path.'.'.$key.' applies only to provider '.$owner
                        .'; remove it or set provider: '.$owner.'.',
                    );
                }
            }
        }

        return array_filter($values, static fn (string $value): bool => $value !== '');
    }

    /** @return list<string> A nonempty list of KINDS without repeats, in the given order. */
    public static function kinds(mixed $value, string $path): array
    {
        if (!is_array($value) || $value === [] || !array_is_list($value)
            || array_filter($value, 'is_string') !== $value
            || array_diff($value, self::KINDS) !== []
            || count(array_unique($value)) !== count($value)
        ) {
            throw new \InvalidArgumentException(
                $path.' must list at least one of '.implode(', ', self::KINDS)
                .', each once.',
            );
        }

        return $value;
    }
}
