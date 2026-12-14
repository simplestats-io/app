<?php

namespace App\Http\Controllers;

use App\Enums\RecommendationHintType;
use App\Models\Team;
use App\Services\RecommendationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RecommendationController extends Controller
{
    public function __construct(private readonly RecommendationService $recommendations) {}

    public function index(Request $request): Response
    {
        abort_unless(RecommendationService::isEnabled(), 404);

        $team = $this->recommendations->personalTeam($request->user());

        abort_unless($team instanceof Team, 403);

        return Inertia::render('Recommendations/Index', [
            'link' => $this->recommendations->linkFor($team),
            'stats' => $this->recommendations->stats($team),
            'recommendedGetsDiscount' => filled(config('app.recommendation.discount_code')),
            'maxMonthsPerYear' => config('app.recommendation.max_months_per_year'),
        ]);
    }

    /**
     * The public recommendation link. It lands on the home page with UTMs, so our own tracking
     * attributes the visit, and keeps the code in the session for the registration.
     */
    public function show(Request $request, string $code): RedirectResponse
    {
        abort_unless(RecommendationService::isEnabled(), 404);

        if ($request->user() === null && $this->recommendations->findRecommender($code) !== null) {
            $this->recommendations->remember($code);
        }

        return redirect()->to('/?'.http_build_query(['utm_source' => 'recommendation', 'utm_campaign' => $code]));
    }

    public function hideHint(Request $request): RedirectResponse
    {
        $validated = $request->validate(['type' => ['required', Rule::enum(RecommendationHintType::class)]]);

        $request->user()->updateSettings(RecommendationHintType::from($validated['type'])->hiddenSetting(), true);

        return back();
    }
}
