<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * A GRANT by Subschema install the built-in banner's privacy request form can
 * post to (privacy_requests.grant_url and site_key). GRANT's intake contract:
 * POST {grant_url}/intake/privacy-requests with the public site key GRANT
 * issued, which only lets the origins GRANT lists submit requests that the
 * requester must confirm by email.
 */
final class ConsentGrantIntake
{
    public const SITE_KEY_PATTERN = '/^gsk_[0-9a-f]{40}$/D';
    /** Appended to grant_url: the GRANT endpoint that takes the form. */
    public const INTAKE_PATH = '/intake/privacy-requests';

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

    /** The intake endpoint for a validated grant_url. */
    public static function url(string $grantUrl): string
    {
        return $grantUrl.self::INTAKE_PATH;
    }
}
