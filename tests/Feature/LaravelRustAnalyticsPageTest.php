<?php

beforeEach(function (): void {
    $this->skipUnlessSaas();
});

it('serves the laravel for rust analytics page with the keyword first in title and description', function (): void {
    $this->get(route('laravel-rust-analytics'))
        ->assertOk()
        ->assertSee('<title inertia>Laravel for Rust Analytics: Server-Side from Day One | '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="Laravel for Rust analytics with the official '.config('app.name').' crate:', false)
        ->assertSee('hreflang="de" href="'.rtrim(config('app.url'), '/').'/de/laravel-rust-analytics"', false);
});

it('serves the localized laravel for rust analytics page', function (): void {
    $this->get('/de/laravel-rust-analytics')
        ->assertOk()
        ->assertSee('<title inertia>Laravel for Rust Analytics: serverseitig ab dem ersten Tag | '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="Laravel for Rust Analytics mit dem offiziellen', false);
});
