<?php

declare(strict_types=1);

namespace App\Entities\WebsiteScope;

/**
 * Where one setting's value comes from, for a website or group: its own
 * value, its group's, All websites' or an environment variable's.
 */
final class SettingSource
{
    public const OWN = 'own';
    public const GROUP = 'group';
    public const ALL_WEBSITES = 'all_websites';
    public const ENVIRONMENT = 'environment';

    /**
     * @param string $kind one of the constants
     * @param string $text what the page and the command line show, such as
     *                     "From All websites" or "Set for this website"
     * @param bool $sameAsInherited an own value equal to the one it replaces
     * @param int $websitesSetting for a group: its websites with their own value
     */
    public function __construct(
        public readonly string $kind,
        public readonly string $text,
        public readonly bool $sameAsInherited = false,
        public readonly int $websitesSetting = 0,
    ) {
        $kinds = [self::OWN, self::GROUP, self::ALL_WEBSITES, self::ENVIRONMENT];
        if (!in_array($kind, $kinds, true)) {
            throw new \InvalidArgumentException('Unknown setting source.');
        }
    }

    /** Only a website's or group's own value can be reset. */
    public function canReset(): bool
    {
        return $this->kind === self::OWN;
    }

    /** "2 websites set their own value", for a group, or '' when none do. */
    public function websitesNote(): string
    {
        return match ($this->websitesSetting) {
            0 => '',
            1 => '1 website sets its own value',
            default => $this->websitesSetting.' websites set their own value',
        };
    }
}
