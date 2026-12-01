<?php

namespace App\Helpers;

use SimpleStatsIo\PhpClient\Rules\PagePath;

class PagePathHelper
{
    /**
     * Shared by entry pages and page views so the same page reads identically in both.
     */
    public static function normalize(?string $path): ?string
    {
        return PagePath::normalize($path);
    }
}
