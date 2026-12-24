<?php

declare(strict_types=1);

namespace App\Entities\ConsentBanner;

/** The two consent banners this installation serves for each website. */
enum HostedBanner: string
{
    /** `consent_manager`, served from /cmp-lite/sites/<site>/consent.js. */
    case BuiltIn = 'builtin';
    /** `standalone_consent`, served from /standalone-cmp/sites/<site>/consent.js. */
    case Standalone = 'standalone';

    public function label(): string
    {
        return match ($this) {
            self::BuiltIn => 'Built-in banner',
            self::Standalone => 'Standalone banner',
        };
    }
}
