<?php

namespace App\Http\Requests\Api;

use App\Enums\StatsRangeType;
use App\Rules\HttpUrl;
use App\Validators\BaseStatsValidator;
use Carbon\CarbonImmutable;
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
     * @return array<string, list<string|HttpUrl>>
     */
    public function rules(): array
    {
        return [
            'time' => ['required', 'date_format:Y-m-d H:i:s P'],
            'url' => ['required', 'string', 'max:2048', new HttpUrl],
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
