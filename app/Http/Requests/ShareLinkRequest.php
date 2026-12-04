<?php

namespace App\Http\Requests;

use App\Models\ShareLink;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ShareLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', [ShareLink::class, $this->route('project')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'show_revenue' => ['required', 'boolean'],
            'show_breakdowns' => ['required', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:today'],
        ];
    }
}
