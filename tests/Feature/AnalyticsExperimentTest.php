<?php

use App\Models\User;
use App\Services\AnalyticsExperiment;

beforeEach(function (): void {
    $this->skipUnlessSaas();

    config(['services.google_analytics_experiment.measurement_id' => 'G-TEST123']);
});

it('tracks guests on marketing pages', function (): void {
    $this->get('/privacy-policy')
        ->assertOk()
        ->assertSee('id="analytics-experiment"', false)
        ->assertSee('G-TEST123', false)
        ->assertSee('const tracksGuest = true;', false);
});

it('never tracks logged-in users but lets them withdraw', function (): void {
    $this->actingAs(User::factory()->withPersonalTeam()->create())
        ->get('/privacy-policy')
        ->assertOk()
        ->assertSee('id="analytics-experiment"', false)
        ->assertSee('const tracksGuest = false;', false);
});

it('only runs on marketing pages', function (): void {
    $experiment = resolve(AnalyticsExperiment::class);

    expect($experiment->isMarketingPage('Home/LandingPage'))->toBeTrue()
        ->and($experiment->isMarketingPage('Blog/Show'))->toBeTrue()
        ->and($experiment->isMarketingPage('PrivacyPolicy'))->toBeTrue()
        ->and($experiment->isMarketingPage('ShareLinks/Show'))->toBeFalse()
        ->and($experiment->isMarketingPage('Auth/ResetPassword'))->toBeFalse()
        ->and($experiment->isMarketingPage('Dashboard/Index'))->toBeFalse();

    $this->get('/login')
        ->assertOk()
        ->assertDontSee('id="analytics-experiment"', false);
});

it('does nothing while no measurement id is set', function (): void {
    config(['services.google_analytics_experiment.measurement_id' => null]);

    $this->get('/privacy-policy')
        ->assertOk()
        ->assertDontSee('id="analytics-experiment"', false)
        ->assertDontSee('googletagmanager', false);
});
