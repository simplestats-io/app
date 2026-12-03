<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LaravelGoAnalyticsController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Home/LaravelGoAnalytics', [
            'meta' => [
                'title' => __('Laravel Go Analytics: Server-Side from Day One').' | '.config('app.name'),
                'description' => __('Laravel Go analytics with the official :app Go module: track visitors, registrations, payments and page views server-side. No cookies of its own, no ad blocker losses.', ['app' => config('app.name')]),
            ],
        ]);
    }
}
