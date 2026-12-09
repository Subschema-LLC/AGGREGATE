<?php

declare(strict_types=1);

namespace App\Integrations\WebsiteScope;

use App\Service\AggregateConfigLoader;
use App\Service\BotTrafficSettings;
use App\Service\CollectionControlsForm;
use App\Service\CollectionProfile;
use App\Service\CustomDataSettings;
use Symfony\Component\HttpFoundation\ParameterBag;

/**
 * Collection controls' scope settings read from a configuration, and turned
 * into the page's form fields and back, with the page's own checks.
 */
final class CollectionFormValues
{
    private const CONSENT = CustomDataSettings::GOOGLE_CONSENT_MODE_KEY;
    private const BOTS = BotTrafficSettings::KEY;
    private const PHRASES = BotTrafficSettings::USER_AGENTS_KEY;
    private const TRACKING = 'anonymous_tracking_enabled';
    private const GEO = 'anonymous_geo_enabled';

    /**
     * The values a page for this configuration shows, as the controller does.
     *
     * @return array<string, mixed>
     */
    public static function read(AggregateConfigLoader $config): array
    {
        $paths = $config->getWithEnvFallback('anonymous_excluded_paths', []);
        if (is_string($paths)) {
            $paths = preg_split('/[\r\n,]+/', $paths) ?: [];
        }
        $level = $config->getWithEnvFallback('anonymous_geo_level', 'macro_region');
        $level = is_string($level) ? strtolower(trim($level)) : 'macro_region';
        $geoPath = $config->getWithEnvFallback('anonymous_geo_database_path', '');
        $bots = new BotTrafficSettings($config);

        $paths = is_array($paths) ? array_values(array_filter($paths, 'is_string')) : [];
        $levels = CollectionControlsForm::GEO_LEVELS;

        return [
            CollectionProfile::KEY => (new CollectionProfile($config))->name(),
            self::TRACKING => $config->getBoolWithEnvFallback(self::TRACKING, true),
            'anonymous_excluded_paths' => $paths,
            self::GEO => $config->getBoolWithEnvFallback(self::GEO, false),
            'anonymous_geo_level' => in_array($level, $levels, true) ? $level : 'macro_region',
            'anonymous_geo_database_path' => is_string($geoPath) ? trim($geoPath) : '',
            self::CONSENT => (new CustomDataSettings($config))->googleConsentMode(),
            self::BOTS => $bots->mode(),
            self::PHRASES => $bots->userAgents(),
        ];
    }

    /**
     * The settings this configuration holds but cannot use.
     *
     * @return list<string>
     */
    public static function invalid(AggregateConfigLoader $config): array
    {
        $invalid = [];
        if ((new CustomDataSettings($config))->hasInvalidGoogleConsentMode()) {
            $invalid[] = self::CONSENT;
        }
        if ((new BotTrafficSettings($config))->isInvalid()) {
            array_push($invalid, self::BOTS, self::PHRASES);
        }

        return $invalid;
    }

    /**
     * @param array<string, mixed> $fields
     *
     * @return array<string, mixed>
     */
    public static function fromForm(array $fields, AggregateConfigLoader $deployment): array
    {
        $bag = new ParameterBag($fields);
        $form = CollectionControlsForm::fromSubmission($bag, new CustomDataSettings($deployment));
        $values = array_intersect_key($form['settings'], array_flip([
            CollectionProfile::KEY,
            self::TRACKING,
            'anonymous_excluded_paths',
            self::GEO,
            'anonymous_geo_level',
            'anonymous_geo_database_path',
        ]));
        $consent = CustomDataSettings::normalizeGoogleConsentMode($bag->get(self::CONSENT));
        $modes = implode(', ', CustomDataSettings::GOOGLE_CONSENT_MODES);
        $values[self::CONSENT] = $consent ?? throw new \InvalidArgumentException(
            'Google Consent Mode signals must be one of '.$modes.'.',
        );
        $values[self::BOTS] = BotTrafficSettings::normalizeMode($bag->get(self::BOTS))
            ?? throw new \InvalidArgumentException('Bot traffic must be label or drop.');
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/', (string) $bag->get(self::PHRASES, '')) ?: []),
            static fn (string $line): bool => $line !== '',
        ));
        $values[self::PHRASES] = BotTrafficSettings::normalizeUserAgents($lines)
            ?? throw new \InvalidArgumentException('The bot phrase list is not valid.');

        return $values;
    }

    /**
     * @param array<string, mixed> $values
     *
     * @return array<string, string>
     */
    public static function toForm(array $values): array
    {
        $truthy = [true, 1, '1', 'true', 'yes', 'on'];
        $bool = static fn (mixed $value): string => in_array($value, $truthy, true) ? '1' : '0';
        $lines = static fn (mixed $value): string => is_array($value)
            ? implode("\n", array_map('strval', $value))
            : (string) $value;
        $text = static fn (string $key): string => (string) ($values[$key] ?? '');

        return [
            CollectionProfile::KEY => $text(CollectionProfile::KEY),
            self::TRACKING => $bool($values[self::TRACKING] ?? false),
            'anonymous_excluded_paths' => $lines($values['anonymous_excluded_paths'] ?? []),
            self::GEO => $bool($values[self::GEO] ?? false),
            'anonymous_geo_level' => $text('anonymous_geo_level'),
            'anonymous_geo_database_path' => $text('anonymous_geo_database_path'),
            self::CONSENT => $text(self::CONSENT),
            self::BOTS => $text(self::BOTS),
            self::PHRASES => $lines($values[self::PHRASES] ?? []),
        ];
    }
}
