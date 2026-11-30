<?php

namespace App\Helpers;

class MarkdownHelper
{
    /**
     * Tracked values (utm_campaign, referrers, page paths) come from visitors. In a
     * Markdown mail a crafted `[text](url)` would turn into a clickable link, a pipe
     * would break a table. HTML is escaped by Blade and must stay out of here, an
     * escaped `<` would show up as `&lt;`.
     */
    public static function escape(string $value): string
    {
        return (string) preg_replace('/([\\\\`*_{}\[\]()#!|~])/', '\\\\$1', $value);
    }
}
