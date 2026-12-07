<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * A Formspree form the built-in banner's privacy request form can post to
 * (privacy_requests.formspree_form). The operator gives only the form ID, so
 * the banner can only ever post to Formspree's own form address; the browser
 * checks the address again with FORM_URL_PATTERN, as the standalone banner does.
 */
final class ConsentFormspreeForm
{
    public const FORM_ID_PATTERN = '/^[A-Za-z0-9]{1,40}$/D';
    public const FORM_URL_PREFIX = 'https://formspree.io/f/';
    /** The address the banner accepts, mirrored in public/consent.js. */
    public const FORM_URL_PATTERN = '~^https://formspree\.io/f/[A-Za-z0-9]+$~D';

    /** Empty, or 1–40 letters and digits: the part after https://formspree.io/f/. */
    public static function formId(mixed $value, string $path): string
    {
        $value = is_string($value) ? trim($value) : $value;
        if (!is_string($value)
            || ($value !== '' && preg_match(self::FORM_ID_PATTERN, $value) !== 1)
        ) {
            throw new \InvalidArgumentException(
                $path.' must be the Formspree form ID only: the 1–40 letters and digits '
                .'after '.self::FORM_URL_PREFIX.' in the form’s endpoint.',
            );
        }

        return $value;
    }

    /** The form's endpoint for a validated form ID. */
    public static function url(string $formId): string
    {
        return self::FORM_URL_PREFIX.$formId;
    }
}
