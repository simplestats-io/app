<?php

namespace App\Services;

use BeyondCode\LaravelFavicon\Generators\EnvironmentGenerator;
use Illuminate\Http\Response;

class AllowlistedFaviconGenerator extends EnvironmentGenerator
{
    private const array ICONS = [
        'apple-touch-icon.png',
        'favicon-32x32.png',
        'favicon-16x16.png',
    ];

    public function generate(string $icon): Response
    {
        abort_unless($this->shouldGenerateFavicon() && in_array($icon, self::ICONS, true), 404);

        return parent::generate(public_path($icon));
    }
}
