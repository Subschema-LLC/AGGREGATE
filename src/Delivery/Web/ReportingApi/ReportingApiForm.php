<?php

declare(strict_types=1);

namespace App\Delivery\Web\ReportingApi;

use App\Service\ReportingApi\ReportingApiSettings;
use Symfony\Component\HttpFoundation\InputBag;

/**
 * Reads the settings form of the API tokens page. A field the page did not offer,
 * or that an environment variable locks, is not sent and so is not changed.
 */
final class ReportingApiForm
{
    /**
     * @param InputBag<bool|float|int|string> $form
     *
     * @return array<string, mixed> the submitted settings, for ReportingApiSettings::save()
     */
    public static function settings(InputBag $form): array
    {
        $settings = [];
        if ($form->has('private_views')) {
            $settings[ReportingApiSettings::PRIVATE_VIEWS] = match ($form->get('private_views')) {
                '1' => true,
                '0' => false,
                default => throw new \InvalidArgumentException(
                    'Choose whether the API may serve private views.',
                ),
            };
        }
        if ($form->has('max_page_size')) {
            $size = trim((string) $form->get('max_page_size'));
            $settings[ReportingApiSettings::MAX_PAGE_SIZE] = $size;
        }
        if ($form->has('own_activity_website')) {
            $token = trim((string) $form->get('own_activity_website'));
            $settings[ReportingApiSettings::OWN_ACTIVITY_WEBSITE] = $token;
        }

        return $settings;
    }
}
