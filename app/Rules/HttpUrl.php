<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Laravel's "url" rule rejects characters that browsers send unencoded in a query
 * string ("|", "{", a "%" without an escape), so a real page URL would fail. This
 * rule accepts what parse_url() reads as an http or https URL with a host.
 */
class HttpUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $url = is_string($value) ? parse_url($value) : false;

        if (! is_array($url) || ! in_array(Str::lower($url['scheme'] ?? ''), ['http', 'https'], true) || ($url['host'] ?? '') === '') {
            $fail('The :attribute must be a http or https URL.');
        }
    }
}
