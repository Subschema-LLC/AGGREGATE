<?php

declare(strict_types=1);

namespace App\Entities\ConsentManager;

/**
 * Default wording for builtin and standalone consent banners.
 */
final class ConsentDefaultText
{
    public const BUILTIN = [
        'title' => '{name}: privacy choices',
        'description' => 'Choose which optional categories to allow. Enhanced analytics '
            .'uses browser identifiers and additional event details. Tags in each selected '
            .'category may load third-party scripts.',
        'details' => [
            'Coarse anonymous measurement may continue after rejection. You can change '
            .'your choice here at any time. Withdrawal removes analytics identifiers '
            .'and stops future enhanced detail; it does not erase stored history.',
            'After withdrawal, reload this page to stop optional scripts already loaded. '
            .'Tags configured to require no consent can run regardless of these choices. '
            .'See this website’s privacy notice for its data, purposes, and providers.',
        ],
        'categories_legend' => 'Optional categories',
        'categories' => ['analytics' => 'Enhanced analytics'],
        'category_tags' => 'Includes: {tags}',
        'reject' => 'Reject all optional categories',
        'accept' => 'Accept all optional categories',
        'save' => 'Save selected choices',
        'reopen' => 'Privacy choices',
        'dismiss' => 'Close this notice',
        'dismiss_reject' => 'Reject all optional categories and close',
        'privacy_link' => 'Read this website’s privacy notice',
        'status_applied' => 'Your privacy choices have been applied.',
        'status_not_saved' => 'This choice could not be saved; choose again on your next visit.',
        'status_other_tab' => 'Your privacy choices were updated in another tab.',
        'request_link' => 'Make a privacy request',
        'request_title' => 'Privacy request',
        'request_intro' => 'Ask this website about the personal data it holds about you. '
            .'We email you a link to confirm the request before anyone acts on it.',
        'request_type' => 'What would you like to ask for?',
        'request_access' => 'Get a copy of my data',
        'request_correct' => 'Correct my data',
        'request_delete' => 'Delete my data',
        'request_opt_out' => 'Stop selling or sharing my data',
        'request_email' => 'Email address',
        'request_name' => 'Name (optional)',
        'request_details' => 'Details (optional)',
        'request_submit' => 'Send request',
        'request_back' => 'Back to privacy choices',
        'request_sending' => 'Sending your request…',
        'request_sent' => 'Check your email. We sent a link to confirm this request; '
            .'it is not sent on until you open it.',
        'request_failed' => 'This request could not be sent. Try again later or contact '
            .'this website another way.',
        // Shown in place of request_intro and request_sent when the form posts
        // to Formspree, which sends no confirmation email.
        'request_formspree_intro' => 'Ask this website’s operator about the personal data '
            .'it holds about you. The operator reviews each request.',
        'request_formspree_disclosure' => 'Submitting this form sends your request type, email '
            .'address, and optional name and details to Formspree, a third-party form service, '
            .'for this website’s operator. Nothing is sent until you submit. No visitor '
            .'identifier or page address is added. Do not include sensitive information.',
        'request_formspree_sent' => 'Your request was sent to Formspree for this website’s '
            .'operator, who must review and process it. Sending it does not erase stored data.',
        'tracker_list_link' => 'Trackers on this website',
        'tracker_list_title' => 'Trackers this website lists',
        'tracker_list_intro' => 'This is the list of trackers this website’s operator set up '
            .'in this banner, grouped by consent category. It may not be complete: anything '
            .'the website loads outside these settings is not listed.',
        'tracker_list_anonymous' => 'This website’s anonymous measurement: coarse counts of '
            .'pages and events, without browser identifiers. It may continue when you reject '
            .'optional categories.',
        'tracker_list_enhanced' => 'This website’s enhanced analytics: browser identifiers and '
            .'additional event details.',
        'tracker_list_no_consent' => 'Runs without a consent choice',
        'tracker_list_empty' => 'Nothing is listed in this category.',
        'tracker_list_allowed' => 'Allowed now',
        'tracker_list_denied' => 'Not allowed now',
        'tracker_list_back' => 'Back to privacy choices',
        ...ConsentDeclarationText::TEXT,
        ...ConsentDoNotSellText::TEXT,
        'view_close' => 'Close privacy settings',
    ];

    public const STANDALONE = [
        'title' => '{name}: privacy choices',
        'description' => 'Choose which optional categories to allow. They start denied. '
            .'You can change your choices at any time.',
        'details' => [
            'These choices apply to connected tools. If this website uses privacy-minimized '
            .'analytics, coarse measurement may continue after rejection. '
            .'See its privacy notice for the actual data and providers.',
        ],
        'privacy_link' => 'Read this website’s privacy notice',
        'reject' => 'Reject optional categories',
        'accept' => 'Accept optional categories',
        'manage' => 'Manage choices',
        'save' => 'Save selected choices',
        'reopen' => 'Privacy choices',
        'close' => 'Close privacy settings',
        'dismiss' => 'Close this notice',
        'dismiss_reject' => 'Reject optional categories and close',
        'settings_label' => 'Privacy settings',
        'preferences_tab' => 'Preferences',
        'requests_tab' => 'Privacy request',
        'preferences_intro' => 'Allow only the categories you choose. Rejection and withdrawal '
            .'stop future actions in connected tools. Scripts already loaded may continue '
            .'until you reload, and their cookies and stored history are not automatically erased.',
        'categories_legend' => 'Optional categories',
        'categories' => [
            'analytics' => 'Analytics (enhanced details when connected to the analytics tracker)',
        ],
        'category_tags' => 'Includes: {tags}',
        'opt_out' => 'Opt out of sale, sharing, or targeted advertising in connected tools',
        'opt_out_help' => 'This opt-out disables the marketing category and signals connected '
            .'providers. It cannot enforce choices for tools that are not connected or process '
            .'an organization-wide privacy request.',
        'gpc_notice' => 'Your browser sends Global Privacy Control. We keep the advertising '
            .'opt-out on and marketing denied. This signal does not grant analytics consent.',
        'storage_notice' => 'Your category choices, opt-out, policy revision, and save time are '
            .'stored in this browser for up to {days} days. No visitor identifier is added.',
        'status_applied' => 'Your privacy choices have been applied.',
        'status_not_saved' => 'They could not be saved. Choose again on your next visit.',
        'status_other_tab' => 'Privacy choices were updated in another tab.',
        'request_disclosure' => 'Submitting this form sends your email address, request type, '
            .'and optional message to Formspree for this website’s operator. Nothing is sent until '
            .'you submit. No visitor identifier or page URL is added. Do not include sensitive '
            .'information.',
        'request_email' => 'Email address',
        'request_type' => 'Request type',
        'request_access' => 'Access my data',
        'request_delete' => 'Delete my data',
        'request_correct' => 'Correct my data',
        'request_opt_out' => 'Opt out of sale, sharing, or targeted advertising',
        'request_message' => 'Message (optional, up to 2,000 characters)',
        'request_submit' => 'Submit privacy request',
        'request_invalid' => 'Enter a valid email address and request type, and keep your '
            .'message within 2,000 characters.',
        'request_unavailable' => 'This request could not be sent. Use the contact information '
            .'in this website’s privacy notice.',
        'request_sending' => 'Sending your request to Formspree…',
        'request_failed' => 'Your request could not be submitted. Your entries are still here; '
            .'retry or use the contact information in this website’s privacy notice.',
        'request_sent' => 'Your request was submitted to Formspree for this website’s operator. '
            .'The operator must review and process it; submission does not erase stored data.',
        'request_grant_disclosure' => 'Submitting this form sends your email address, request '
            .'type, and optional message to this website’s GRANT install, the service its '
            .'operator uses for privacy requests. GRANT emails you a link to confirm the request, '
            .'and nothing is acted on until you open it. Nothing is sent until you submit. '
            .'No visitor identifier or page address is added. Do not include sensitive '
            .'information.',
        'request_grant_sending' => 'Sending your request to this website’s GRANT install…',
        'request_grant_sent' => 'Check your email: this website’s GRANT install sent you a link '
            .'to confirm this request. Nothing is acted on until you open it, and confirming it '
            .'does not erase stored data.',
    ];
}
