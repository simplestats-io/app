<?php

it('puts the target keyword first in the landing page title and description', function (): void {
    $this->skipUnlessSaas();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('<title inertia>Laravel Analytics with Revenue Attribution | '.config('app.name').'</title>', false)
        ->assertSee('<meta name="description" content="Laravel analytics that shows', false);
});

it('keeps the brand prefix for pages with their own meta title', function (): void {
    $this->skipUnlessSaas();

    $this->get('/compliance/gdpr')
        ->assertOk()
        ->assertSee('<title inertia>'.config('app.name').' - ', false);
});
