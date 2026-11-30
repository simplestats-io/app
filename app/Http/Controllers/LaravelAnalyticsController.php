<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LaravelAnalyticsController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Home/LaravelAnalytics', [
            'meta' => [
                'title' => __('Laravel Analytics: Client-Side or Server-Side?').' | '.config('app.name'),
                'description' => __('Laravel analytics compared: Google Analytics, Plausible and Fathom vs. server-side tracking inside your app. What each one sees, what it misses, and a 5 minute setup.'),
            ],
        ]);
    }
}
