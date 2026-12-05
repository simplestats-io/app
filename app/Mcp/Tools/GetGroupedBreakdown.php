<?php

namespace App\Mcp\Tools;

use App\DTOs\StatsFilterDto;
use App\Mcp\Tools\Concerns\ResolvesMcpUser;
use App\Mcp\Tools\Concerns\ResolvesStatsFilters;
use App\Models\StatsCustomPropertyName;
use App\Services\StatsDetailsService;
use App\Services\StatsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Throwable;

#[Description('Break down stats by a dimension (e.g. track_referer, track_source, track_campaign, location_country, device_platform, keywords, custom_event_name, custom_property) for a date range. Answers questions like "which referrer brings the most revenue", "which Google keywords bring visitors" or "compare registrations per hero_variant". Returns the top entries sorted by the given metric.')]
#[IsReadOnly]
class GetGroupedBreakdown extends Tool
{
    use ResolvesMcpUser;
    use ResolvesStatsFilters;

    public const string CUSTOM_PROPERTY_TYPE = 'custom_property';

    private const array SORTS = ['net', 'visitors', 'reg', 'cr', 'dau', 'arpu', 'views', 'vpv', 'bounce_rate', 'triggered', 'clicks', 'impressions', 'ctr', 'position', 'est_net'];

    private const array MONEY_KEYS = ['net', 'gross', 'arpu', 'arpv', 'arps', 'arpdau', 'mrr', 'est_net'];

    private const array DEFAULT_SORTS = [
        StatsService::TOP_PAGES_TYPE => 'views',
        StatsService::KEYWORDS_TYPE => 'clicks',
        'custom_event_name' => 'triggered',
        self::CUSTOM_PROPERTY_TYPE => 'reg',
    ];

    public function __construct(protected StatsDetailsService $statsDetailsService) {}

    /**
     * Team-scoped: the local (stdio) server runs without a user, where HasTeamScope does not apply.
     */
    public function shouldRegister(): bool
    {
        return $this->signedInUser() !== null;
    }

    public function handle(Request $request): Response|ResponseFactory
    {
        try {
            $request->validate([
                'dimension' => ['required', Rule::in($this->dimensions())],
                'sort' => ['nullable', Rule::in(self::SORTS)],
                'limit' => ['nullable', 'integer', 'min:1', 'max:25'],
                'property' => ['required_if:dimension,'.self::CUSTOM_PROPERTY_TYPE, 'nullable', 'string', 'max:255'],
                'lifetime' => ['nullable', 'boolean'],
                ...$this->rangeRules(),
            ]);

            $filters = $this->resolveFilters($request);
            $dimension = $request->get('dimension');
            $lifetime = $request->boolean('lifetime');
            $propertyNameId = null;

            if ($dimension === self::CUSTOM_PROPERTY_TYPE) {
                $property = $request->get('property');
                $propertyNameId = $this->resolvePropertyNameId($filters, $property);

                if ($propertyNameId === null) {
                    return Response::error("Unknown custom property \"{$property}\" for this scope. Use list-stats-capabilities to see the custom_property_names per project.");
                }
            }

            $rows = $this->centsToCurrency($this->statsDetailsService->getGroupedData(
                $filters,
                $propertyNameId === null ? $dimension : 'property',
                (int) ($request->get('limit') ?? 10),
                $request->get('sort') ?? self::DEFAULT_SORTS[$dimension] ?? 'net',
                propertyNameId: $propertyNameId,
                lifetime: $lifetime,
                withViews: true,
            ), self::MONEY_KEYS);

            return Response::structured([
                'scope' => $this->describeScope($filters),
                'dimension' => $dimension,
                'rows' => $rows,
                'note' => $rows === []
                    ? 'No data for this range/filter.'
                    : 'Monetary values are in the scope currency, per-range. A name of "Direct / Unknown" means no referrer was recorded. If the requested sort is not available for this project, results fall back to sorting by net revenue. views are all pages viewed by the visitors of a row (for page_entry: by visitors who entered there, not views of that page); views of a single page are in the top_pages dimension.'
                        .($dimension === 'custom_event_name' ? ' For custom events, visitors is the total number of visitors in the range (the same for every row), triggered the unique users or visitors who fired the event, cr = triggered / visitors in %, net the revenue of the users who fired it.' : '')
                        .($dimension === self::CUSTOM_PROPERTY_TYPE ? ' For custom properties, every row is one value of the property: visitors and reg are the visitors and registrations that carry the value, cr = reg / visitors in %, net the revenue of those users.' : '')
                        .($dimension === self::CUSTOM_PROPERTY_TYPE && $lifetime ? ' lifetime is on: counts and revenue ignore the date range.' : '')
                        .($dimension === StatsService::KEYWORDS_TYPE ? ' keywords come from Google Search Console: clicks and impressions in Google search, ctr in %, position is the average ranking (lower is better), est_net is an estimate (the keyword\'s share of its landing pages\' traffic times their revenue), say so when quoting it. Search Console data lags about two days and other filters do not apply to it.' : ''),
            ]);
        } catch (ValidationException $e) {
            return Response::error('Invalid arguments: '.collect($e->errors())->flatten()->implode(' '));
        } catch (Throwable $e) {
            report($e);

            return Response::error('Could not load breakdown. The error was reported, tell the user to try again or rephrase.');
        }
    }

    /**
     * @return list<string>
     */
    private function dimensions(): array
    {
        return [...StatsService::getStatsTypesFlat()->all(), StatsService::TOP_PAGES_TYPE, StatsService::KEYWORDS_TYPE, self::CUSTOM_PROPERTY_TYPE];
    }

    /**
     * Like the dashboard, the "All projects" scope merges same-named properties
     * of all projects, so the lowest id serves as the representative.
     * HasTeamScope and HasProjectAccessScope keep foreign and hidden projects out.
     */
    private function resolvePropertyNameId(StatsFilterDto $filters, string $property): ?int
    {
        $names = fn () => StatsCustomPropertyName::query()
            ->when($filters->projectId !== StatsFilterDto::TRACK_ALL, fn ($query) => $query->where('project_id', $filters->projectId));

        // Exact first: the dashboard merges by exact name, so "Plan" and "plan" are different properties.
        $id = $names()->where('name', $property)->min('id')
            ?? $names()->whereRaw('LOWER(name) = LOWER(?)', [$property])->min('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'dimension' => $schema->string()
                ->enum($this->dimensions())
                ->required()
                ->description('The dimension to group by. Use list-stats-capabilities to see all dimensions with titles.'),
            'sort' => $schema->string()
                ->enum(self::SORTS)
                ->description('Metric to sort by: net (net revenue, default), visitors, reg (registrations), cr (conversion rate), dau (active users), arpu, views, vpv (views per visitor), bounce_rate. top_pages sorts by views or visitors, keywords by clicks (default), impressions, ctr, position or est_net. custom_event_name sorts by triggered (default), visitors, cr, net or views, custom_property by reg (default), visitors, cr, net or views.'),
            'limit' => $schema->integer()
                ->description('Number of top entries to return (1-25, default 10).'),
            'property' => $schema->string()
                ->description('Custom property name (e.g. hero_variant), required for the custom_property dimension. Each row is one value of it. See custom_property_names in list-stats-capabilities.'),
            'lifetime' => $schema->boolean()
                ->description('custom_property only: ignore the date range and count all-time visitors, registrations and revenue per value (the dashboard\'s "Lifetime" toggle). Default false.'),
            ...$this->rangeSchema($schema),
        ];
    }
}
