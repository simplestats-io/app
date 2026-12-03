<?php

beforeEach(function (): void {
    $this->skipUnlessSaas();
});

it('serves the laravel go analytics page with the keyword first in title and description', function (): void {
    $this->get(route('laravel-go-analytics'))
        ->assertOk()
        ->assertSee('<title inertia>Laravel Go Analytics: Server-Side from Day One | '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="Laravel Go analytics with the official '.config('app.name').' Go module:', false)
        ->assertSee('hreflang="de" href="'.rtrim(config('app.url'), '/').'/de/laravel-go-analytics"', false);
});

it('serves the localized laravel go analytics page', function (): void {
    $this->get('/de/laravel-go-analytics')
        ->assertOk()
        ->assertSee('<title inertia>Laravel Go Analytics: serverseitig ab dem ersten Tag | '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="Laravel Go Analytics mit dem offiziellen', false);
});
