<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * Default wording of each banner's California view (the Do Not Sell or Share
 * link and the view it opens), kept apart so the main wording list stays
 * readable. CHECK says the same, except how to undo an opt-out. It describes what the banner
 * does in this browser and claims no legal compliance.
 */
final class ConsentDoNotSellText
{
    public const TEXT = [
        'do_not_sell_link' => 'Do Not Sell or Share My Personal Information',
        'do_not_sell_title' => 'Do Not Sell or Share My Personal Information',
        'do_not_sell_intro' => 'You can opt out of this website selling or sharing your personal '
            .'information, including sharing it for targeted advertising. Opting out turns off '
            .'the categories below in this browser and tells this website’s connected tools.',
        'do_not_sell_categories' => 'Turned off when you opt out: {categories}',
        'do_not_sell_no_categories' => 'This website lists no optional category that it sells '
            .'or shares. Opting out still records your choice in this browser.',
        'do_not_sell_opted_out' => 'You have opted out in this browser.',
        'do_not_sell_not_opted_out' => 'You have not opted out in this browser.',
        'do_not_sell_gpc' => 'Your browser sends Global Privacy Control, which this website '
            .'treats as a request to opt out in this browser. To undo it, turn the signal off '
            .'in your browser.',
        'do_not_sell_undo' => 'To undo this, go back to privacy choices and choose again.',
        'do_not_sell_scope' => 'This choice is saved in this browser only. Make it again on '
            .'other browsers and devices. To ask this website to stop selling or sharing '
            .'personal information it already holds, send a privacy request.',
        'do_not_sell_button' => 'Opt out of selling and sharing',
        'do_not_sell_request' => 'Send an opt-out request',
        'do_not_sell_back' => 'Back to privacy choices',
    ];

    private const LABEL = 120;
    private const PARAGRAPH = 1000;

    public const LIMITS = [
        'do_not_sell_link' => self::LABEL, 'do_not_sell_title' => self::LABEL,
        'do_not_sell_intro' => self::PARAGRAPH, 'do_not_sell_categories' => self::LABEL,
        'do_not_sell_no_categories' => self::PARAGRAPH, 'do_not_sell_opted_out' => self::LABEL,
        'do_not_sell_not_opted_out' => self::LABEL, 'do_not_sell_gpc' => self::PARAGRAPH,
        'do_not_sell_undo' => self::PARAGRAPH,
        'do_not_sell_scope' => self::PARAGRAPH, 'do_not_sell_button' => self::LABEL,
        'do_not_sell_request' => self::LABEL, 'do_not_sell_back' => self::LABEL,
    ];
}
