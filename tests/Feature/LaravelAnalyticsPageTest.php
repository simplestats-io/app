<?php

beforeEach(function (): void {
    $this->skipUnlessSaas();
});

it('serves the laravel analytics page with the keyword first in title and description', function (): void {
    $this->get(route('laravel-analytics'))
        ->assertOk()
        ->assertSee('<title inertia>Laravel Analytics: Client-Side or Server-Side? | '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="Laravel analytics compared:', false)
        ->assertSee('hreflang="de" href="'.rtrim(config('app.url'), '/').'/de/laravel-analytics"', false);
});

it('serves the localized laravel analytics page', function (): void {
    $this->get('/de/laravel-analytics')
        ->assertOk()
        ->assertSee('<title inertia>Laravel Analytics: clientseitig oder serverseitig? | '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="Laravel Analytics im Vergleich:', false);
});
