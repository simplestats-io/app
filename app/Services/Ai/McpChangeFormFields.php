<?php

namespace App\Services\Ai;

use App\Helpers\AppHelper;
use App\Models\AdSpend;
use App\Models\Campaign;
use App\Models\Project;
use App\Models\Team;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Server\Tool as McpTool;

/**
 * The form open-change-form shows for a writing tool: one field per parameter of
 * the tool's input schema, typed from it, with the choices the signed-in user may
 * pick (projects and campaigns through the team and project access scopes). The
 * tool still validates everything when the form is submitted.
 *
 * @phpstan-type Option array{value: int|string, label: string}
 * @phpstan-type Field array{key: string, label: string, type: string, value: mixed, display: string, required: bool, stored: mixed, hint?: string, options?: list<Option>}
 */
class McpChangeFormFields
{
    /** Ids naming what an update changes: the form shows them, the person cannot pick another. */
    private const array SUBJECT_KEYS = ['project_id', 'campaign_id', 'ad_spend_id'];

    private const string ALL_PROJECTS_LABEL = 'All projects';

    /** Tools that span all projects when project_id is 0 or omitted. */
    private const array ALL_PROJECTS_TOOLS = ['create-campaign'];

    public function writingTool(string $name): ?McpTool
    {
        return collect(AiPendingActionService::WRITE_TOOLS)
            ->map(fn (string $class): McpTool => resolve($class))
            ->first(fn (McpTool $tool): bool => $tool->name() === $name && $tool->eligibleForRegistration());
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return list<Field>
     *
     * @throws ValidationException when an id names nothing the user may access
     */
    public function describe(McpTool $tool, array $arguments): array
    {
        $schema = (array) $tool->toArray()['inputSchema'];
        $properties = (array) ($schema['properties'] ?? []);
        $required = (array) ($schema['required'] ?? []);
        $current = $this->currentValues($tool->name(), $arguments);
        $fields = [];

        foreach ($properties as $key => $property) {
            $property = (array) $property;
            $proposed = ($arguments[$key] ?? null) !== null;
            $isRequired = in_array($key, $required, true);
            $options = $this->options($tool->name(), $key, $property);
            $type = $this->type($key, $property, $options, $isRequired && $proposed);
            $stored = $current[$key] ?? null;
            $value = $proposed ? $arguments[$key] : $stored;

            // An omitted scope runs for all projects, so the form must say so instead of looking unset.
            if ($key === 'project_id' && $value === null && in_array($tool->name(), self::ALL_PROJECTS_TOOLS, true)) {
                $value = 0;
            }

            if ($options !== null && $value !== null) {
                $value = $this->matchOptions($key, $value, $options, strict: $type === 'fixed' || in_array($key, ['project_id', 'project_ids'], true));
            }

            $field = [
                'key' => $key,
                'label' => AiPendingActionService::LABELS[$key] ?? Str::headline($key),
                'type' => $type,
                'value' => $value,
                'display' => $type === 'fixed' ? $this->optionLabel($value, $options ?? []) : '',
                'required' => $isRequired,
                'stored' => $stored,
            ];

            if ($options !== null && $type !== 'fixed') {
                $field['options'] = $options;
            }

            if ($key === 'project_ids') {
                $field['hint'] = 'None ticked: access to all projects.';
            }

            $fields[] = $field;
        }

        return $fields;
    }

    /**
     * The arguments come from the submitted entries alone, so a host that asks
     * before submit-change-form runs shows the whole change; only fixed subjects
     * come from the form. An entry equal to the stored value is no change, and an
     * emptied stored value is cleared, since the tools keep what they are not sent.
     *
     * @param  list<Field>  $fields
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    public function apply(array $fields, array $values): array
    {
        $fields = collect($fields)->keyBy('key');
        $arguments = $fields->where('type', 'fixed')->map(fn (array $field): mixed => $field['value'])->all();
        $editable = $fields->reject(fn (array $field): bool => $field['type'] === 'fixed');

        foreach (Arr::only($values, $editable->keys()->all()) as $key => $value) {
            $field = $editable[$key];
            $value = $this->coerce($field, $value);
            $stored = $this->coerce($field, $field['stored']);

            if ($value === $stored) {
                continue;
            }

            $arguments[$key] = $value ?? (in_array($field['type'], ['multi', 'list'], true) ? [] : '');
        }

        return $arguments;
    }

    /**
     * What an update changes is shown with its stored values, so the person sees
     * what is there before overwriting it.
     *
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function currentValues(string $toolName, array $arguments): array
    {
        return match ($toolName) {
            'update-project' => $this->currentProject($arguments['project_id'] ?? null),
            'update-team-settings' => Team::query()->whereKey(AppHelper::getTeamId())->first()?->only(['name', 'currency', 'timezone']) ?? [],
            'update-campaign' => $this->campaign($arguments['campaign_id'] ?? null)?->only(['name']) ?? [],
            'update-ad-spend' => $this->currentAdSpend($arguments['ad_spend_id'] ?? null),
            'record-ad-spend' => ['currency' => Team::query()->whereKey(AppHelper::getTeamId())->value('currency')],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function currentProject(mixed $projectId): array
    {
        $project = is_numeric($projectId) ? Project::query()->whereKey((int) $projectId)->first() : null;

        if (! $project instanceof Project) {
            return [];
        }

        return [
            'name' => $project->name,
            'domain' => $project->domain,
            'usages' => Project::getUsages()->filter(fn (array $usage): bool => $project->hasUsages([$usage['bit']]))->keys()->all(),
            'flags' => Project::getFlags()->filter(fn (array $flag): bool => $project->hasFlags([$flag['bit']]))->keys()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function currentAdSpend(mixed $uuid): array
    {
        $adSpend = $this->adSpends()->firstWhere('uuid', $uuid);

        if (! $adSpend instanceof AdSpend) {
            return [];
        }

        return [
            'name' => $adSpend->name,
            'utm_source' => $adSpend->utm_source,
            'amount' => round($adSpend->amount / 100, 2),
            'currency' => $adSpend->currency,
            'starts_on' => $adSpend->starts_on->toDateString(),
            'ends_on' => $adSpend->ends_on->toDateString(),
        ];
    }

    /**
     * @param  array<string, mixed>  $property
     * @param  list<Option>|null  $options
     */
    private function type(string $key, array $property, ?array $options, bool $isGivenSubject): string
    {
        if ($isGivenSubject && in_array($key, self::SUBJECT_KEYS, true)) {
            return 'fixed';
        }

        if ($options !== null) {
            return ($property['type'] ?? null) === 'array' ? 'multi' : 'choice';
        }

        return match ($property['type'] ?? null) {
            'integer', 'number' => 'number',
            'array' => 'list',
            'boolean' => 'boolean',
            default => match (true) {
                $key === 'email' => 'email',
                Str::endsWith($key, ['_on', '_date']) => 'date',
                default => 'text',
            },
        };
    }

    /**
     * @param  array<string, mixed>  $property
     * @return list<Option>|null
     */
    private function options(string $toolName, string $key, array $property): ?array
    {
        $enum = $property['enum'] ?? $property['items']['enum'] ?? null;

        return match (true) {
            $key === 'project_id' => [
                ...(in_array($toolName, self::ALL_PROJECTS_TOOLS, true) ? [['value' => 0, 'label' => self::ALL_PROJECTS_LABEL]] : []),
                ...$this->projectOptions(),
            ],
            $key === 'project_ids' => $this->projectOptions(),
            $key === 'campaign_id' => Campaign::query()
                ->with('project:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (Campaign $campaign): array => [
                    'value' => (string) $campaign->getRouteKey(),
                    'label' => $campaign->name.' ('.($campaign->spansAllProjects() ? self::ALL_PROJECTS_LABEL : $campaign->project?->name).')',
                ])
                ->all(),
            $key === 'ad_spend_id' => $this->adSpends()
                ->map(fn (AdSpend $adSpend): array => ['value' => (string) $adSpend->getRouteKey(), 'label' => $this->adSpendLabel($adSpend)])
                ->values()
                ->all(),
            $key === 'usages' => $this->definitionOptions(Project::getUsages()),
            $key === 'flags' => $this->definitionOptions(Project::getFlags()),
            $key === 'timezone' => array_map(fn (string $zone): array => ['value' => $zone, 'label' => $zone], timezone_identifiers_list()),
            is_array($enum) => array_map(fn (string $value): array => ['value' => $value, 'label' => Str::headline($value)], $enum),
            default => null,
        };
    }

    /**
     * @return list<Option>
     */
    private function projectOptions(): array
    {
        return Project::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Project $project): array => ['value' => $project->id, 'label' => $project->name])
            ->all();
    }

    /**
     * @param  Collection<string, array{bit: int, name: string, descr: string}>  $definitions
     * @return list<Option>
     */
    private function definitionOptions(Collection $definitions): array
    {
        return $definitions->map(fn (array $definition, string $key): array => ['value' => $key, 'label' => $definition['name']])->values()->all();
    }

    /**
     * @return Collection<int, AdSpend>
     */
    private function adSpends(): Collection
    {
        return AdSpend::query()->whereHas('campaign')->with('campaign')->latest('starts_on')->get();
    }

    private function campaign(mixed $uuid): ?Campaign
    {
        return is_string($uuid) && Str::isUuid($uuid) ? Campaign::query()->where('uuid', $uuid)->first() : null;
    }

    private function adSpendLabel(AdSpend $adSpend): string
    {
        return sprintf(
            '%s: %s %s, %s to %s',
            $adSpend->campaign->name,
            number_format($adSpend->amount / 100, 2, '.', ''),
            $adSpend->currency,
            $adSpend->starts_on->toDateString(),
            $adSpend->ends_on->toDateString(),
        );
    }

    /**
     * Maps a proposed value onto the typed option values, so the select shows what
     * will be sent. Ids must name something the user may access.
     *
     * @param  list<Option>  $options
     *
     * @throws ValidationException
     */
    private function matchOptions(string $key, mixed $value, array $options, bool $strict): mixed
    {
        $matched = collect(Arr::wrap($value))->map(function (mixed $item) use ($key, $options, $strict): mixed {
            $match = $this->optionValue($item, $options);

            if ($match === null && $strict) {
                throw ValidationException::withMessages([$key => "The {$key} names nothing in the accessible projects. Look it up with the matching list tool."]);
            }

            return $match ?? $item;
        });

        return is_array($value) ? $matched->values()->all() : $matched->first();
    }

    /**
     * @param  list<Option>  $options
     */
    private function optionValue(mixed $value, array $options): int|string|null
    {
        return collect($options)->first(fn (array $option): bool => Str::lower((string) $option['value']) === Str::lower((string) $value))['value'] ?? null;
    }

    /**
     * @param  list<Option>  $options
     */
    private function optionLabel(mixed $value, array $options): string
    {
        return collect($options)->firstWhere('value', $value)['label'] ?? (string) $value;
    }

    /**
     * @param  Field  $field
     */
    private function coerce(array $field, mixed $value): mixed
    {
        if (in_array($field['type'], ['multi', 'list'], true)) {
            $items = is_array($value) ? $value : preg_split('/\R/', (string) $value);
            $items = collect($items ?: [])
                ->map(fn (mixed $item): mixed => is_string($item) ? trim($item) : $item)
                ->reject(fn (mixed $item): bool => $item === '' || $item === null)
                ->map(fn (mixed $item): mixed => $field['type'] === 'multi' ? ($this->optionValue($item, $field['options'] ?? []) ?? $item) : $item)
                ->values();

            if ($items->isEmpty()) {
                return null;
            }

            return $field['type'] === 'multi' ? $items->sort()->values()->all() : $items->all();
        }

        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return match ($field['type']) {
            'number' => $this->number((string) $value),
            'boolean' => filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE),
            'choice' => $this->optionValue($value, $field['options'] ?? []) ?? $value,
            default => is_string($value) ? trim($value) : $value,
        };
    }

    /**
     * Accepts "49.90" as well as "49,90"; anything else goes to the tool's validation as is.
     */
    private function number(string $value): int|float|string
    {
        $normalized = str_replace(',', '.', trim($value));

        if (! is_numeric($normalized)) {
            return trim($value);
        }

        return str_contains($normalized, '.') ? (float) $normalized : (int) $normalized;
    }
}
