<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * When the built-in banner asks a visitor again: after consent_lifetime_days,
 * or when revision changes, for example with a new privacy notice. Both are off
 * by default, so a saved choice stands until the visitor changes it. CHECK has
 * the same two settings.
 */
final class ConsentRenewal
{
    public const KEYS = ['consent_lifetime_days', 'revision'];
    public const MAX_DAYS = 365;

    /**
     * @param array<string, mixed> $settings
     * @return array{consent_lifetime_days?: int, revision?: string}
     */
    public static function validate(array $settings, string $path): array
    {
        $result = [];
        if (array_key_exists('consent_lifetime_days', $settings)) {
            $days = $settings['consent_lifetime_days'];
            if (!is_int($days) || $days < 1 || $days > self::MAX_DAYS) {
                throw new \InvalidArgumentException(
                    $path.'.consent_lifetime_days must be a whole number from 1 to '
                    .self::MAX_DAYS.'.',
                );
            }
            $result['consent_lifetime_days'] = $days;
        }
        if (array_key_exists('revision', $settings)) {
            $result['revision'] = ConsentText::wording(
                $settings['revision'],
                64,
                $path.'.revision',
            );
        }

        return $result;
    }

    /**
     * @param array<string, mixed> $validated
     * @return array{consentLifetimeDays?: int, revision?: string}
     */
    public static function toBrowserConfig(array $validated): array
    {
        $browser = [];
        if (isset($validated['consent_lifetime_days'])) {
            $browser['consentLifetimeDays'] = $validated['consent_lifetime_days'];
        }
        if (isset($validated['revision'])) {
            $browser['revision'] = $validated['revision'];
        }

        return $browser;
    }
}
