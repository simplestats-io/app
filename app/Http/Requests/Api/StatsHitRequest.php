<?php

namespace App\Http\Requests\Api;

use App\Enums\StatsRangeType;
use App\Validators\BaseStatsValidator;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StatsHitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge((new BaseStatsValidator)->prepareForValidation([
            'time' => $this->input('time') ?? CarbonImmutable::now('UTC')->format(StatsRangeType::DATE_FORMAT.' P'),
        ]));
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        return [
            'time' => ['required', 'date_format:Y-m-d H:i:s P'],
            // Not the "url" rule: it rejects characters that browsers send unencoded in a
            // query string ("|", "{", a "%" without an escape). The service reads the URL
            // with parse_url(), so the same function decides here.
            'url' => ['bail', 'required', 'string', 'max:2048', function (string $attribute, mixed $value, Closure $fail): void {
                $url = parse_url($value);

                if (! is_array($url) || ! in_array(strtolower($url['scheme'] ?? ''), ['http', 'https'], true) || ($url['host'] ?? '') === '') {
                    $fail('The :attribute must be a http or https URL.');
                }
            }],
            'method' => ['required', 'string', 'max:16'],
            'status' => ['required', 'integer', 'between:100,599'],
            'content_type' => ['nullable', 'string', 'max:255'],
            'ip' => ['nullable', 'ip'],
            'user_agent' => ['nullable', 'string', 'max:2048'],
            'headers' => ['nullable', 'array', 'max:20'],
            'headers.*' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
