<?php

declare(strict_types=1);

namespace App\Delivery\Web\ConsentManager;

use App\Security\Access\DashboardPages;

/** The Consent manager's dashboard routes and the level each needs, for DashboardPages. */
final class ConsentManagerRoutes
{
    public const PAGES = [
        'app_consent_manager' => ['consent_manager', DashboardPages::VIEW],
        'app_consent_manager_save' => ['consent_manager', DashboardPages::EDIT],
        'app_consent_banner_history' => ['consent_manager', DashboardPages::VIEW],
        'app_consent_banner_history_show' => ['consent_manager', DashboardPages::VIEW],
    ];
}
