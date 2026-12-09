<?php

declare(strict_types=1);

namespace App\Features\WebsiteScope\DescribeScopeSettings;

use App\Entities\WebsiteScope\SettingSource;

/**
 * The layers one website or group reads its settings through: its own values,
 * its group's (for a website in one) or All websites', and, for a group, the
 * values its websites set for themselves.
 */
final class ScopeLayers
{
    /**
     * @param array<string, mixed> $own
     * @param array{name: string, own: array<string, mixed>} $parent
     * @param list<array<string, mixed>> $websites
     */
    public function __construct(
        private readonly array $own,
        private readonly array $parent,
        private readonly string $word,
        private readonly array $websites,
    ) {
    }

    public function source(string $key, bool $sameAsInherited, bool $locked): SettingSource
    {
        if ($locked) {
            $variable = strtoupper($key);

            return new SettingSource(
                SettingSource::ENVIRONMENT,
                'Set by the '.$variable.' environment variable',
            );
        }
        $count = count(array_filter(
            $this->websites,
            static fn (array $set): bool => array_key_exists($key, $set),
        ));
        if (array_key_exists($key, $this->own)) {
            $text = 'Set for this '.$this->word;
            if ($sameAsInherited) {
                $text .= ', same as '.$this->parent['name'];
            }

            return new SettingSource(SettingSource::OWN, $text, $sameAsInherited, $count);
        }
        if (array_key_exists($key, $this->parent['own'])) {
            return new SettingSource(SettingSource::GROUP, 'From '.$this->parent['name']);
        }

        return new SettingSource(SettingSource::ALL_WEBSITES, 'From All websites', false, $count);
    }
}
