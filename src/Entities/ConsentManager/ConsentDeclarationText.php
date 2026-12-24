<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * Wording for the trackers and cookies the operator lists by hand: in the
 * tracker list, and in the declaration table on the website's own page. CHECK
 * uses the same words.
 */
final class ConsentDeclarationText
{
    public const LIMITS = [
        'tracker_list_cookies' => 120, 'tracker_list_policy' => 120,
        'declaration_caption' => 120, 'declaration_name' => 120,
        'declaration_provider' => 120, 'declaration_category' => 120,
        'declaration_purpose' => 120, 'declaration_duration' => 120,
        'declaration_necessary' => 120,
    ];

    public const TEXT = [
        'tracker_list_cookies' => 'Cookies and storage',
        'tracker_list_policy' => 'Cookies and privacy',
        'declaration_caption' => 'Cookies and similar storage',
        'declaration_name' => 'Name',
        'declaration_provider' => 'Provider',
        'declaration_category' => 'Category',
        'declaration_purpose' => 'Purpose',
        'declaration_duration' => 'Duration',
        'declaration_necessary' => 'Necessary',
    ];
}
