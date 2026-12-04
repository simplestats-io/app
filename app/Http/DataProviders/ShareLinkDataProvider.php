<?php

namespace App\Http\DataProviders;

use App\DTOs\StatsFilterDto;
use App\Enums\ComparisonType;
use App\Enums\StatsRangePreset;
use App\Enums\StatsRangeType;
use App\Models\Project;
use App\Models\ShareLink;
use App\Services\RefererService;
use App\Services\StatsDetailsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;

/**
 * Builds the public view of a share link. Everything is an allowlist: a value
 * only reaches the page when it is picked here, so new dashboard features never
 * become public by accident.
 */
class ShareLinkDataProvider
{
    public const array PRESETS = [
        StatsRangePreset::LAST_7_DAYS,
        StatsRangePreset::LAST_30_DAYS,
        StatsRangePreset::LAST_12_WEEKS,
        StatsRangePreset::LAST_6_MONTHS,
        StatsRangePreset::THIS_YEAR,
        StatsRangePreset::LAST_YEAR,
    ];

    public const StatsRangePreset DEFAULT_PRESET = StatsRangePreset::LAST_30_DAYS;

    private const array STAT_KEYS = ['date', 'date_clear', 'pd_visitor', 'pd_reg', 'pd_cr', 'lt_reg', 'pd_dau', 'pd_nau', 'lt_reg2dau', 'pd_view', 'pd_viewer', 'pd_bounce', 'pd_vpv', 'pd_bounce_rate'];

    // Paying-user counts belong here too: with revenue hidden they would still reveal how many customers pay.
    private const array REVENUE_STAT_KEYS = ['pd_net', 'pd_gross', 'pd_fee', 'lt_net', 'lt_visitor', 'lt_arpv', 'lt_arpu', 'lt_arppu', 'pd_arpdau', 'lt_pu', 'lt_reg2pu', 'pd_dapu', 'pd_napu'];

    private const array TOP_LIST_TYPES = ['track_referer', 'location_country'];

    private const int TOP_LIST_LIMIT = 10;

    public function __construct(
        private readonly StatsDetailsService $statsDetailsService,
        private readonly RefererService $refererService,
    ) {}

    public function resolvePreset(mixed $requested): StatsRangePreset
    {
        $preset = is_string($requested) ? StatsRangePreset::tryFrom($requested) : null;

        return in_array($preset, self::PRESETS, true) ? $preset : self::DEFAULT_PRESET;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(ShareLink $share, StatsRangePreset $preset): array
    {
        $project = $share->project;
        $usage = $share->show_revenue
            ? $project->usage
            : $project->usage & ~(Project::USAGE_PAYMENTS | Project::USAGE_SUBSCRIPTION);

        $filters = $this->filters($project, $preset);
        $statKeys = $share->show_revenue ? [...self::STAT_KEYS, ...self::REVENUE_STAT_KEYS] : self::STAT_KEYS;
        $withMrr = (bool) ($usage & Project::USAGE_SUBSCRIPTION);

        return [
            'project' => [
                'name' => $project->name,
                'domain' => $project->domain,
                'usage' => $usage,
                'flags' => $project->flags,
            ],
            'stats' => $this->pickStats($this->statsDetailsService->getStats($filters), $statKeys),
            'mrrSeries' => $withMrr ? $this->statsDetailsService->getMrrTimeSeries($filters) : null,
            'topLists' => $share->show_breakdowns && ($usage & Project::USAGE_VISITORS) ? $this->topLists($filters) : null,
            'filters' => [
                'project_id' => 0,
                'preset' => $preset->value,
                'range_type' => $filters->rangeType->value,
                'range_amount' => $filters->rangeAmount,
                'range_start' => $filters->rangeStart->format('Y-m-d'),
                'comparison' => $filters->comparison,
            ],
            'presets' => collect(self::PRESETS)->map(fn (StatsRangePreset $option): array => ['id' => $option->value, 'name' => $option->title()])->all(),
            'usageBits' => Project::getUsages()->mapWithKeys(fn (array $item, string $key): array => [$key => $item['bit']]),
            'flagBits' => Project::getFlags()->mapWithKeys(fn (array $item, string $key): array => [$key => $item['bit']]),
            'pageViews' => $this->statsDetailsService->getPageViewsState($filters),
            'rangeCurrent' => now()->format($filters->rangeType->dateFormat()['php']),
            'teamCurrency' => $share->team->currency,
        ];
    }

    private function filters(Project $project, StatsRangePreset $preset): StatsFilterDto
    {
        $range = $preset->range($project->id);
        $rangeType = StatsRangeType::from($range['range_type']);
        $rangeStart = CarbonImmutable::parse($range['range_start']);

        return new StatsFilterDto(
            projectId: $project->id,
            rangeAmount: (int) $range['range_amount'],
            rangeType: $rangeType,
            rangeStart: $rangeStart->isToday() ? now() : $rangeStart->endOfDay(),
            comparison: ComparisonType::NO->value,
            preset: $preset,
        );
    }

    /**
     * @param  array<int|string, array<string, mixed>>  $stats
     * @param  array<int, string>  $keys
     * @return array<int|string, array<string, mixed>>
     */
    private function pickStats(array $stats, array $keys): array
    {
        return array_map(fn (array $stat): array => Arr::only($stat, $keys), $stats);
    }

    /**
     * Plain top lists without drill-down: visitors only, no revenue columns.
     *
     * @return array<string, array<int, array{name: string|null, label: string|null, visitors: int}>>
     */
    private function topLists(StatsFilterDto $filters): array
    {
        $topReferers = $this->refererService->getTopReferers();

        return collect(self::TOP_LIST_TYPES)
            ->mapWithKeys(fn (string $type): array => [$type => collect($this->statsDetailsService->getGroupedData($filters, $type, self::TOP_LIST_LIMIT, 'visitors'))
                ->map(fn (array $row): array => [
                    'name' => $row['name'] ?? null,
                    'label' => $topReferers->get($row['name'] ?? '') ?? $row['name'] ?? null,
                    'visitors' => (int) ($row['visitors'] ?? 0),
                ])
                ->values()
                ->all(),
            ])
            ->all();
    }
}
