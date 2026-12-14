<?php

test('serves only the known favicon files', function (string $path): void {
    config(['favicon.enabled_environments.testing' => ['text' => 'Test', 'color' => '#00F', 'background_color' => '#00F']]);

    $this->get('/laravel-favicon/'.$path)->assertNotFound();
})->with([
    'unknown.png',
    'svg/app_logo.svg',
    'images/favicon-32x32.png',
    'FAVICON-32X32.PNG',
]);

test('serves no favicon outside the enabled environments', function (): void {
    $this->get('/laravel-favicon/favicon-32x32.png')->assertNotFound();
});

test('serves a known favicon in an enabled environment', function (): void {
    if (! extension_loaded('gd')) {
        $this->markTestSkipped('GD is not available.');
    }

    config(['favicon.enabled_environments.testing' => ['text' => 'Test', 'color' => '#00F', 'background_color' => '#00F']]);

    $this->get('/laravel-favicon/favicon-32x32.png')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
});
