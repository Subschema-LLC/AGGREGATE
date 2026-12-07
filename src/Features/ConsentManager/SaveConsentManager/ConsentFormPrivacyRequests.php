<?php

declare(strict_types=1);

namespace App\Features\ConsentManager\SaveConsentManager;

use App\Entities\ConsentManager\ConsentPrivacyRequests;

/**
 * The page's Privacy requests part: the privacy_requests mapping as form
 * values, and the change a submitted form makes to it. Its wording is under
 * text, with the rest of the banner's. The entity checks the values on save.
 */
final class ConsentFormPrivacyRequests
{
    public const KIND_LABELS = [
        'access' => 'Get a copy of their data',
        'correct' => 'Correct their data',
        'delete' => 'Delete their data',
        'opt_out' => 'Stop selling or sharing their data',
    ];

    /**
     * The new privacy_requests value: null removes it (everything at its
     * default). Addresses and keys are kept while the form is off, and a
     * saved order of kinds is kept while the same kinds stay chosen.
     *
     * @param array<string, mixed> $saved The website's validated consent_manager
     * @return array<string, bool|string|list<string>>|null
     */
    public static function changes(mixed $submitted, array $saved): ?array
    {
        $kinds = is_array($submitted) ? ($submitted['kinds'] ?? []) : null;
        if (!is_array($submitted) || !is_array($kinds)
            || array_diff(array_keys($submitted), ConsentPrivacyRequests::KEYS) !== []
            || !in_array($submitted['enabled'] ?? '0', ['0', '1'], true)
            || !is_string($submitted['grant_url'] ?? '')
            || !is_string($submitted['site_key'] ?? '')
            || array_filter($kinds, 'is_string') !== $kinds
        ) {
            throw new \InvalidArgumentException(
                'The privacy request settings were malformed. Nothing was saved.',
            );
        }
        $changes = ($submitted['enabled'] ?? '0') === '1' ? ['enabled' => true] : [];
        $url = trim($submitted['grant_url'] ?? '');
        if ($url !== '') {
            $changes['grant_url'] = $url;
        }
        $key = trim($submitted['site_key'] ?? '');
        if ($key !== '') {
            $changes['site_key'] = $key;
        }
        $kinds = array_key_exists('kinds', $submitted) ? array_values(array_unique(array_filter(
            $kinds,
            static fn (string $kind): bool => $kind !== '',
        ))) : ConsentPrivacyRequests::KINDS;
        $savedKinds = $saved['privacy_requests']['kinds'] ?? ConsentPrivacyRequests::KINDS;
        if (count($kinds) === count($savedKinds) && array_diff($kinds, $savedKinds) === []) {
            $kinds = $savedKinds;
        }
        // While the form is off, choosing no kinds keeps the default ones.
        $keepDefault = $kinds === [] && !isset($changes['enabled']);
        if ($kinds !== ConsentPrivacyRequests::KINDS && !$keepDefault) {
            $changes['kinds'] = $kinds;
        }

        return $changes === [] ? null : $changes;
    }

    /**
     * @param array<string, mixed> $consent
     * @return array{enabled: bool, grant_url: string, site_key: string, kinds: list<string>}
     */
    public static function values(array $consent): array
    {
        $saved = $consent['privacy_requests'] ?? [];

        return [
            'enabled' => ($saved['enabled'] ?? false) === true,
            'grant_url' => $saved['grant_url'] ?? '',
            'site_key' => $saved['site_key'] ?? '',
            'kinds' => $saved['kinds'] ?? ConsentPrivacyRequests::KINDS,
        ];
    }

    /**
     * A rejected submission's entries, shown again over the saved values.
     *
     * @param array<string, mixed> $form
     * @return array<string, mixed>
     */
    public static function fromSubmission(mixed $submitted, array $form): array
    {
        if (!is_array($submitted)) {
            return $form;
        }
        if (in_array($submitted['enabled'] ?? null, ['0', '1'], true)) {
            $form['enabled'] = $submitted['enabled'] === '1';
        }
        foreach (['grant_url', 'site_key'] as $key) {
            if (is_string($submitted[$key] ?? null)) {
                $form[$key] = substr($submitted[$key], 0, 2048);
            }
        }
        if (is_array($submitted['kinds'] ?? null)) {
            $form['kinds'] = array_values(array_intersect(
                ConsentPrivacyRequests::KINDS,
                array_filter($submitted['kinds'], 'is_string'),
            ));
        }

        return $form;
    }
}
