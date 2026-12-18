<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The built-in banner's optional California view (consent_manager.do_not_sell).
 *
 * A "Do Not Sell or Share My Personal Information" link in the banner's row of
 * links opens a view inside the banner, as the privacy request form opens. Its
 * button turns off the categories the website sells or shares and keeps the
 * visitor's other choices. categories names those categories; without it,
 * marketing and advertising, where the website has them. Off by default; while
 * off, the browser gets nothing about it. The wording describes what the banner
 * does and makes no claim that a website meets any law.
 */
final class ConsentDoNotSell
{
    public const KEYS = ['enabled', 'categories'];
    public const DEFAULT_CATEGORIES = ['marketing', 'advertising'];

    /** @return array{enabled: bool, categories?: list<string>} */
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
        if (array_key_exists('categories', $settings)) {
            $result['categories'] = ConsentCategories::categoryList(
                $settings['categories'],
                $path.'.categories',
            );
        }

        return $result;
    }

    /**
     * The categories the view turns off; the banner leaves out any it does not
     * have. Nothing while the view is off.
     *
     * @param array<string, mixed> $validated
     * @return array{categories: list<string>}|null
     */
    public static function toBrowserConfig(array $validated): ?array
    {
        if (($validated['enabled'] ?? false) !== true) {
            return null;
        }

        return ['categories' => $validated['categories'] ?? self::DEFAULT_CATEGORIES];
    }
}
