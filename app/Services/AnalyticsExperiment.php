<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Temporary experiment on the SaaS website: guests see a consent banner for GA4, so GA4 visitor
 * counts can be compared with our server-side ones over the same period.
 */
class AnalyticsExperiment
{
    /**
     * Only pages without secrets in the URL (share tokens, reset tokens) may reach GA.
     *
     * @var list<string>
     */
    public const array MARKETING_COMPONENTS = ['Home/', 'Blog/', 'Changelog', 'Dpa', 'Imprint', 'MarkdownPage', 'PrivacyPolicy', 'TermsOfService', 'Trademark'];

    public function measurementId(): ?string
    {
        if (config('app.app_type') !== 'saas') {
            return null;
        }

        return config('services.google_analytics_experiment.measurement_id') ?: null;
    }

    public function isMarketingPage(string $component): bool
    {
        return Str::startsWith($component, self::MARKETING_COMPONENTS);
    }

    public function showsBanner(Request $request): bool
    {
        return $this->measurementId() !== null && $request->user() === null;
    }
}
