<?php

declare(strict_types=1);

namespace App\Entities\PhpRuntime;

/**
 * Whether the PHP version in use is one the PHP project stops fixing security
 * problems in, and the advice to give then. The dates are from
 * https://www.php.net/supported-versions.php.
 *
 * It is advice, never a requirement: the minimum version is decided in
 * App\Service\PhpRequirementResolver. The wording holds before and after the
 * date, so nothing here needs a clock.
 *
 * config/setup.php and the shell installers load this file on its own, before
 * Composer, so it uses no other class.
 */
final class PhpSecurityFixes
{
    /** The oldest supported version, and the last day the PHP project fixes it. */
    public const ENDING_VERSION = '8.2';
    public const LAST_DAY = 'December 31, 2026';
    /** The newest version the CI workflow tests, so advice never names an untested one. */
    public const TESTED_VERSION = '8.3';

    /**
     * The warning for a runtime, or null when it needs none.
     *
     * The website, scheduled tasks and the command line can each run a
     * different PHP, so it says which one was checked.
     *
     * @param string $version PHP_VERSION of the runtime
     * @param string $sapi    PHP_SAPI of the runtime
     */
    public static function warning(string $version, string $sapi): ?string
    {
        if (!str_starts_with($version, self::ENDING_VERSION.'.')) {
            return null;
        }

        return sprintf(
            'This %s runs on PHP %s. The PHP project provides no security fixes for PHP %s after '
            .'%s. This release still works on it, and some Linux distributions keep fixing their '
            .'own PHP packages for longer. When you can, switch the website, its scheduled tasks '
            .'and the command line to PHP %s, which this release is tested on: change it in your '
            .'hosting panel\'s PHP settings, or ask your hosting provider.',
            $sapi === 'cli' ? 'command' : 'website',
            $version,
            self::ENDING_VERSION,
            self::LAST_DAY,
            self::TESTED_VERSION,
        );
    }
}
