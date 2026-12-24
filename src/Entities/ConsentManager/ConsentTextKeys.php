<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * The text keys each consent banner accepts, with their limits in UTF-8 bytes:
 * labels up to 120, paragraphs up to 1,000. `details` is a list of paragraphs
 * and `categories` maps category names to labels. The built-in banner's
 * request_formspree_* keys replace request_intro and request_sent when its
 * privacy request form posts to Formspree, so GRANT's wording never shows there.
 * The standalone banner's request_grant_* keys replace request_disclosure,
 * request_sending and request_sent when its form posts to GRANT, so Formspree's
 * name never shows there.
 */
final class ConsentTextKeys
{
    private const LABEL = 120;
    private const PARAGRAPH = 1000;

    public const LIMITS = [
        'builtin' => [
            'title' => self::LABEL, 'description' => self::PARAGRAPH, 'details' => self::PARAGRAPH,
            'categories_legend' => self::LABEL, 'categories' => self::LABEL,
            'category_tags' => self::LABEL, 'reject' => self::LABEL, 'accept' => self::LABEL,
            'save' => self::LABEL, 'reopen' => self::LABEL, 'dismiss' => self::LABEL,
            'dismiss_reject' => self::LABEL, 'privacy_link' => self::LABEL,
            'status_applied' => self::PARAGRAPH, 'status_not_saved' => self::PARAGRAPH,
            'status_other_tab' => self::PARAGRAPH,
            'request_link' => self::LABEL, 'request_title' => self::LABEL,
            'request_intro' => self::PARAGRAPH, 'request_type' => self::LABEL,
            'request_access' => self::LABEL, 'request_correct' => self::LABEL,
            'request_delete' => self::LABEL, 'request_opt_out' => self::LABEL,
            'request_email' => self::LABEL, 'request_name' => self::LABEL,
            'request_details' => self::LABEL, 'request_submit' => self::LABEL,
            'request_back' => self::LABEL, 'request_sending' => self::PARAGRAPH,
            'request_sent' => self::PARAGRAPH, 'request_failed' => self::PARAGRAPH,
            'request_formspree_intro' => self::PARAGRAPH,
            'request_formspree_disclosure' => self::PARAGRAPH,
            'request_formspree_sent' => self::PARAGRAPH,
            'tracker_list_link' => self::LABEL, 'tracker_list_title' => self::LABEL,
            'tracker_list_intro' => self::PARAGRAPH, 'tracker_list_anonymous' => self::PARAGRAPH,
            'tracker_list_enhanced' => self::PARAGRAPH, 'tracker_list_no_consent' => self::LABEL,
            'tracker_list_empty' => self::LABEL, 'tracker_list_allowed' => self::LABEL,
            'tracker_list_denied' => self::LABEL, 'tracker_list_back' => self::LABEL,
            ...ConsentDeclarationText::LIMITS, ...ConsentDoNotSellText::LIMITS,
            'view_close' => self::LABEL,
        ],
        'standalone' => [
            'title' => self::LABEL, 'description' => self::PARAGRAPH, 'details' => self::PARAGRAPH,
            'privacy_link' => self::LABEL, 'reject' => self::LABEL, 'accept' => self::LABEL,
            'manage' => self::LABEL, 'save' => self::LABEL, 'reopen' => self::LABEL,
            'close' => self::LABEL, 'dismiss' => self::LABEL, 'dismiss_reject' => self::LABEL,
            'settings_label' => self::LABEL, 'preferences_tab' => self::LABEL,
            'requests_tab' => self::LABEL, 'preferences_intro' => self::PARAGRAPH,
            'categories_legend' => self::LABEL, 'categories' => self::LABEL,
            'category_tags' => self::LABEL, 'opt_out' => self::PARAGRAPH,
            'opt_out_help' => self::PARAGRAPH, 'gpc_notice' => self::PARAGRAPH,
            'storage_notice' => self::PARAGRAPH, 'status_applied' => self::PARAGRAPH,
            'status_not_saved' => self::PARAGRAPH, 'status_other_tab' => self::PARAGRAPH,
            'request_disclosure' => self::PARAGRAPH, 'request_email' => self::LABEL,
            'request_type' => self::LABEL, 'request_access' => self::LABEL,
            'request_delete' => self::LABEL, 'request_correct' => self::LABEL,
            'request_opt_out' => self::LABEL, 'request_message' => self::LABEL,
            'request_submit' => self::LABEL, 'request_invalid' => self::PARAGRAPH,
            'request_unavailable' => self::PARAGRAPH, 'request_sending' => self::PARAGRAPH,
            'request_failed' => self::PARAGRAPH, 'request_sent' => self::PARAGRAPH,
            'request_grant_disclosure' => self::PARAGRAPH,
            'request_grant_sending' => self::PARAGRAPH, 'request_grant_sent' => self::PARAGRAPH,
        ],
    ];
}
