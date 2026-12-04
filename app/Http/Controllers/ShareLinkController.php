<?php

namespace App\Http\Controllers;

use App\Helpers\AppHelper;
use App\Http\DataProviders\ShareLinkDataProvider;
use App\Http\Requests\ShareLinkRequest;
use App\Models\Project;
use App\Models\ShareLink;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class ShareLinkController extends Controller
{
    public function show(Request $request, ShareLinkDataProvider $dataProvider, string $token): Response
    {
        $share = ShareLink::findActiveByToken($token);

        abort_if($share === null || $share->project === null, 404);

        $preset = $dataProvider->resolvePreset($request->query('preset'));

        // Acting as the project, like the ingest API: the stats read the share's team and
        // timezone, never the scopes of a visitor who happens to be logged in elsewhere.
        $props = AppHelper::actingForTeam($share->team_id, $share->project, fn (): array => $dataProvider->toArray($share, $preset));

        $response = Inertia::render('ShareLinks/Show', [
            ...$props,
            'token' => $share->token,
        ])->toResponse($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        // The URL carries the secret token, so no third-party asset may receive it as referrer.
        $response->headers->set('Referrer-Policy', 'no-referrer');

        return $response;
    }

    public function store(ShareLinkRequest $request, Project $project): RedirectResponse
    {
        $share = $project->shareLinks()->make([
            ...$request->safe()->except('expires_at'),
            'expires_at' => $request->filled('expires_at')
                ? CarbonImmutable::parse($request->input('expires_at'), $project->team->timezone ?: 'UTC')->endOfDay()->utc()->format('Y-m-d H:i:s')
                : null,
        ]);
        $share->team()->associate($project->team_id);
        $share->creator()->associate($request->user());
        $share->save();

        return back();
    }

    public function destroy(ShareLink $shareLink): RedirectResponse
    {
        $this->authorize('delete', $shareLink);

        $shareLink->delete();

        return back()->banner('Share link revoked.');
    }
}
