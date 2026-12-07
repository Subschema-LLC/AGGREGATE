<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The built-in banner's optional privacy request form (consent_manager.privacy_requests).
 *
 * The form sends a visitor's request straight to a GRANT by Subschema install,
 * which the operator names with its address and the public site key GRANT
 * issued. The key only lets the origins GRANT lists submit requests that the
 * requester must confirm by email, so it may sit in the page. Off by default;
 * while off, the browser gets nothing and the banner makes no request.
 */
final class ConsentPrivacyRequests
{
    public const KEYS = ['enabled', 'grant_url', 'site_key', 'kinds'];
    /** Every request kind GRANT accepts, in default display order. */
    public const KINDS = ['access', 'correct', 'delete', 'opt_out'];
    public const SITE_KEY_PATTERN = '/^gsk_[0-9a-f]{40}$/D';
    /** Appended to grant_url: the GRANT endpoint that takes the form. */
    public const INTAKE_PATH = '/intake/privacy-requests';

    /**
     * Validates the mapping. Only configured keys are returned, with enabled
     * always present; grant_url loses trailing slashes.
     *
     * @return array{enabled: bool, grant_url?: string, site_key?: string, kinds?: list<string>}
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
        $result = ['enabled' => $enabled];
        $url = self::grantUrl($settings['grant_url'] ?? '', $path.'.grant_url');
        if ($url !== '') {
            $result['grant_url'] = $url;
        }
        $key = self::siteKey($settings['site_key'] ?? '', $path.'.site_key');
        if ($key !== '') {
            $result['site_key'] = $key;
        }
        if (array_key_exists('kinds', $settings)) {
            $result['kinds'] = self::kinds($settings['kinds'], $path.'.kinds');
        }
        if ($enabled && ($url === '' || $key === '')) {
            throw new \InvalidArgumentException(
                $path.' needs grant_url and site_key while enabled is true.',
            );
        }

        return $result;
    }

    /**
     * What the banner needs: the full intake URL, the key and the kinds.
     * Nothing while the form is off.
     *
     * @param array<string, mixed> $validated
     * @return array{url: string, siteKey: string, kinds: list<string>}|null
     */
    public static function toBrowserConfig(array $validated): ?array
    {
        if (($validated['enabled'] ?? false) !== true) {
            return null;
        }

        return [
            'url' => $validated['grant_url'].self::INTAKE_PATH,
            'siteKey' => $validated['site_key'],
            'kinds' => $validated['kinds'] ?? self::KINDS,
        ];
    }

    /** Empty, or an absolute HTTPS URL without credentials, query or fragment. */
    public static function grantUrl(mixed $value, string $path): string
    {
        $message = $path.' must be empty or an absolute HTTPS URL of at most 2048 bytes, '
            .'without credentials, a query or a fragment.';
        if (!is_string($value) || strlen($value) > 2048 || preg_match('//u', $value) !== 1
            || preg_match('/[\p{Cc}\s\\\\?#]/u', trim($value)) === 1
        ) {
            throw new \InvalidArgumentException($message);
        }
        $value = rtrim(trim($value), '/');
        if ($value === '') {
            return '';
        }
        $parts = filter_var($value, FILTER_VALIDATE_URL) === false ? false : parse_url($value);
        if (!is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https'
            || ($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])
        ) {
            throw new \InvalidArgumentException($message);
        }

        return $value;
    }

    /** Empty, or gsk_ followed by 40 lowercase hexadecimal digits. */
    public static function siteKey(mixed $value, string $path): string
    {
        if (!is_string($value)
            || ($value !== '' && preg_match(self::SITE_KEY_PATTERN, $value) !== 1)
        ) {
            throw new \InvalidArgumentException(
                $path.' must be the site key from GRANT: gsk_ followed by 40 lowercase '
                .'hexadecimal digits.',
            );
        }

        return $value;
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
