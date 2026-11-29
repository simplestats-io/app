<?php

namespace App\Helpers;

use DeviceDetector\Parser\Client\Browser;

class DeviceNameHelper
{
    /**
     * Live tracking only stores these browser families, every other browser stays empty.
     */
    private const array BROWSER_FAMILIES = ['Chrome', 'Firefox', 'Opera', 'Safari'];

    /**
     * Fathom's browser names that matomo's device detector spells differently.
     */
    private const array FATHOM_BROWSERS = [
        'Samsung Internet' => 'Samsung Browser',
        'UCBrowser' => 'UC Browser',
    ];

    /**
     * Fathom's operating system names mapped to the names matomo's device detector uses.
     */
    private const array FATHOM_PLATFORMS = [
        'OS X' => 'Mac',
        'AndroidOS' => 'Android',
        'Linux' => 'GNU/Linux',
        'ChromeOS' => 'Chrome OS',
        'WindowsMobileOS' => 'Windows Mobile',
        'WindowsPhoneOS' => 'Windows Phone',
        'SymbianOS' => 'Symbian',
    ];

    /**
     * matomo groups Microsoft Edge inside the "Internet Explorer" family for historical
     * reasons, so it is identified by name. Everything else falls back to the family lookup.
     */
    public static function browser(?string $name): ?string
    {
        if ($name === null || $name === '') {
            return null;
        }

        if (in_array($name, ['Microsoft Edge', 'Edge'], true)) {
            return 'Microsoft Edge';
        }

        $family = Browser::getBrowserFamily(self::FATHOM_BROWSERS[$name] ?? $name);

        return in_array($family, self::BROWSER_FAMILIES, true) ? $family : null;
    }

    public static function fathomPlatform(?string $name): ?string
    {
        if ($name === null) {
            return null;
        }

        return self::FATHOM_PLATFORMS[$name] ?? $name;
    }
}
