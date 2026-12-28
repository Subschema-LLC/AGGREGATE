<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\SaveConsentManager;

/**
 * The page's fields for asking visitors again and for terms acceptance. The
 * entities check the values on save.
 */
final class ConsentFormRenewal
{
    public const KEYS = ['consent_lifetime_days', 'revision', 'terms_acceptance'];

    /**
     * @param array<string, mixed> $form
     * @param array<string, mixed> $saved
     * @return array<string, mixed> null for a setting that goes back to its default
     */
    public static function changes(array $form, array $saved): array
    {
        $changes = [];
        foreach (['consent_lifetime_days', 'revision'] as $key) {
            if (!array_key_exists($key, $form)) {
                continue;
            }
            $value = is_string($form[$key]) ? trim($form[$key]) : null;
            if ($value === null || ($key === 'consent_lifetime_days'
                && preg_match('/^\d{0,4}$/D', $value) !== 1)
            ) {
                throw new \InvalidArgumentException(
                    'Ask again after must be a whole number of days. Nothing was saved.',
                );
            }
            $changes[$key] = match (true) {
                $value === '' => null,
                $key === 'consent_lifetime_days' => (int) $value,
                default => $value,
            };
        }
        if (array_key_exists('terms_acceptance', $form)) {
            $changes['terms_acceptance'] = self::terms($form['terms_acceptance'], $saved);
        }

        return $changes;
    }

    /**
     * @param array<string, mixed> $consent
     * @return array<string, mixed>
     */
    public static function values(array $consent): array
    {
        $terms = $consent['terms_acceptance'] ?? [];

        return [
            'consent_lifetime_days' => (string) ($consent['consent_lifetime_days'] ?? ''),
            'revision' => $consent['revision'] ?? '',
            'terms_acceptance' => [
                'enabled' => ($terms['enabled'] ?? false) === true,
                'send_to_grant' => ($terms['send_to_grant'] ?? false) === true,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $submitted
     * @param array<string, mixed> $form
     * @return array<string, mixed>
     */
    public static function fromSubmission(array $submitted, array $form): array
    {
        foreach (['consent_lifetime_days', 'revision'] as $key) {
            if (is_string($submitted[$key] ?? null)) {
                $form[$key] = substr($submitted[$key], 0, 256);
            }
        }
        foreach (['enabled', 'send_to_grant'] as $key) {
            $switch = $submitted['terms_acceptance'][$key] ?? null;
            if (in_array($switch, ['0', '1'], true)) {
                $form['terms_acceptance'][$key] = $switch === '1';
            }
        }

        return $form;
    }

    /**
     * The form has no field for the categories, so the YAML's stay.
     *
     * @param array<string, mixed> $saved
     * @return array<string, mixed>|null
     */
    private static function terms(mixed $form, array $saved): ?array
    {
        if (!is_array($form) || array_diff(array_keys($form), ['enabled', 'send_to_grant']) !== []
            || !in_array($form['enabled'] ?? '0', ['0', '1'], true)
            || !in_array($form['send_to_grant'] ?? '0', ['0', '1'], true)
        ) {
            throw new \InvalidArgumentException(
                'The terms acceptance settings were malformed. Nothing was saved.',
            );
        }
        if (($form['enabled'] ?? '0') !== '1') {
            return null;
        }
        $kept = array_intersect_key($saved['terms_acceptance'] ?? [], ['categories' => true]);

        return ['enabled' => true] + $kept
            + (($form['send_to_grant'] ?? '0') === '1' ? ['send_to_grant' => true] : []);
    }
}
