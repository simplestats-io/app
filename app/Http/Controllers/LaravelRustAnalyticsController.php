<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class LaravelRustAnalyticsController extends Controller
{
    public function show(): Response
    {
        return Inertia::render('Home/LaravelRustAnalytics', [
            'meta' => [
                'title' => __('Laravel for Rust Analytics: Server-Side from Day One').' | '.config('app.name'),
                'description' => __('Laravel for Rust analytics with the official :app crate: track visitors, registrations, payments and page views server-side. No cookies of its own, no ad blocker losses.', ['app' => config('app.name')]),
            ],
        ]);
    }
}
