<?php

namespace App\Http\Requests;

use App\Enums\DataImportType;
use App\Helpers\AppHelper;
use App\Imports\Fathom\FathomApi;
use App\Imports\Fathom\FathomEntries;
use App\Imports\Fathom\FathomImport;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Validator;

class DataImportRequest extends FormRequest
{
    const MIMETYPES = ['xls', 'xlsx', 'csv', 'txt'];

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        // The frontend passes the project's public uuid (from the stats filters).
        $this->merge([
            'project_id' => AppHelper::resolvePublicId(Project::class, $this->input('project_id') ?? 0),
        ]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $accessibleProjectIds = AppHelper::accessibleProjectIds();

        return [
            'project_id' => [
                'required',
                'integer',
                Rule::exists(Project::class, 'id')->where(function ($query): void {
                    $query->where([
                        'team_id' => $this->user()->current_team_id,
                    ]);
                })->when($accessibleProjectIds !== null, fn (Exists $rule): Exists => $rule->whereIn('id', $accessibleProjectIds)),
            ],
            'type' => [
                'required',
                Rule::enum(DataImportType::class),
            ],
            'file' => [
                'required',
                // Fathom writes NUL bytes for an unknown country, so its CSV is detected as binary:
                // only the extension is checked, the import reads the file as CSV anyway
                $this->input('type') === DataImportType::FATHOM->value
                    ? File::default()->extensions(['csv', 'txt'])
                    : File::types(self::MIMETYPES),
            ],
            // optional, and only used for this one import: with it the Fathom import reads the
            // real entries from the Fathom API (issue #414)
            'fathom_api_key' => [
                'exclude_unless:type,'.DataImportType::FATHOM->value,
                'required_with:fathom_site_id',
                'nullable',
                'string',
                'max:200',
                // printable ASCII only: the HTTP client refuses a header with a control character,
                // and its message holds the whole key
                'regex:/^[\x21-\x7E]+$/D',
            ],
            'fathom_site_id' => [
                'exclude_unless:type,'.DataImportType::FATHOM->value,
                'required_with:fathom_api_key',
                'nullable',
                'string',
                'alpha_num:ascii',
                'max:32',
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fathom_api_key.required_with' => 'Enter the Fathom API key that belongs to the site ID.',
            'fathom_api_key.regex' => 'The Fathom API key holds a character that is not part of a key. Please copy it again.',
            'fathom_site_id.required_with' => 'Enter the ID of the Fathom site the API key is used for.',
        ];
    }

    /**
     * A wrong key or site ID is reported in the form, not by a failed import later.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty() || $this->input('type') !== DataImportType::FATHOM->value || ! $this->filled('fathom_api_key')) {
                    return;
                }

                if (! FathomEntries::isDay(FathomImport::firstRow($this->file('file'))['date'] ?? null)) {
                    $validator->errors()->add('file', FathomEntries::NOT_DAILY);

                    return;
                }

                $status = (new FathomApi($this->string('fathom_api_key')->toString(), $this->string('fathom_site_id')->toString()))->status();

                match ($status) {
                    200 => null,
                    401 => $validator->errors()->add('fathom_api_key', 'Fathom does not accept this API key.'),
                    404 => $validator->errors()->add('fathom_site_id', 'This API key has no access to a Fathom site with this ID.'),
                    default => $validator->errors()->add('fathom_api_key', 'The API key could not be checked, Fathom '.($status ? "answered with status {$status}" : 'did not answer').'. Please try again.'),
                };
            },
        ];
    }
}
