<?php

declare(strict_types=1);

namespace App\Entities\BiDisclosure;

/**
 * The consent_mode of a row in the anonymous reporting views. A combined row
 * holds both kinds of traffic because one part was too small to show
 * on its own; it may still be mostly one of them.
 */
final class ConsentMode
{
    public const ANONYMOUS = 'anonymous';
    public const CONSENTED = 'consented';
    public const COMBINED = 'combined';
    public const ALL = [self::ANONYMOUS, self::CONSENTED, self::COMBINED];
}
