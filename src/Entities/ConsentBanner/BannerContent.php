<?php

declare(strict_types=1);

namespace App\Entities\ConsentBanner;

/**
 * What a visitor's browser got for a banner: the settings (wording, colors,
 * buttons, regions, categories) and the script that draws them, which carries
 * the default wording and the stylesheet. The two are kept apart, so banners
 * that differ only in settings share one copy of the script. The request
 * form's service keys are never part of it (RequestFormKeys), nor are the
 * tracker check's settings, which only a tester's console uses: turning the
 * check on changes nothing a visitor sees.
 */
final class BannerContent
{
    /** Where the settings go in the script. */
    public const SETTINGS_MARK = '__BANNER_SETTINGS__';

    /** @var array<string, mixed> */
    public readonly array $settings;

    /** @param array<string, mixed> $settings as the browser got them */
    public function __construct(array $settings, public readonly string $script)
    {
        if (substr_count($script, self::SETTINGS_MARK) !== 1) {
            throw new \InvalidArgumentException(
                'A banner script must mark the place of its settings exactly once.',
            );
        }
        unset($settings['trackerCheck']);
        $this->settings = RequestFormKeys::remove($settings);
    }

    /** ASCII JSON without < > & or quotes from the values, safe inside a script. */
    public function settingsJson(): string
    {
        return json_encode($this->settings, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS
            | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /** Names the script, whatever the settings. */
    public function scriptHash(): string
    {
        return hash('sha256', $this->script);
    }

    /** Equal for two banners exactly when visitors got the same thing. */
    public function fingerprint(): string
    {
        return hash('sha256', $this->scriptHash()."\n".$this->settingsJson());
    }

    /** The script as the browser got it, with its settings in place. */
    public function served(): string
    {
        return str_replace(self::SETTINGS_MARK, $this->settingsJson(), $this->script);
    }
}
