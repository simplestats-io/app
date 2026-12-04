<?php

use App\Models\Project;
use App\Models\ShareLink;
use App\Models\StatsVisitor;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->team = $this->owner->currentTeam;
    $this->project = Project::factory()->create([
        'team_id' => $this->team->id,
        'usage' => Project::USAGE_VISITORS | Project::USAGE_USERS | Project::USAGE_PAYMENTS,
    ]);
});

function foreignTeamUser(): User
{
    $user = User::factory()->withPersonalTeam()->create();
    $user->switchTeam($user->ownedTeams()->first());

    return $user;
}

function shareFor(Project $project, array $attributes = []): ShareLink
{
    return ShareLink::factory()->create([
        'project_id' => $project->id,
        'team_id' => $project->team_id,
        ...$attributes,
    ]);
}

test('a project editor creates a share link', function (): void {
    $this->actingAs($this->owner)
        ->post(route('projects.share-links.store', $this->project), [
            'show_revenue' => true,
            'show_breakdowns' => false,
            'expires_at' => now()->addWeek()->format('Y-m-d'),
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $share = ShareLink::withoutGlobalScopes()->sole();

    expect($share->project_id)->toBe($this->project->id)
        ->and($share->team_id)->toBe($this->team->id)
        ->and($share->created_by)->toBe($this->owner->id)
        ->and($share->show_revenue)->toBeTrue()
        ->and($share->show_breakdowns)->toBeFalse()
        ->and(strlen($share->token))->toBe(40);
});

test('the expiry date ends with the chosen day in the team timezone, stored as UTC', function (): void {
    $this->team->update(['timezone' => 'Asia/Tokyo']);

    $this->actingAs($this->owner)->post(route('projects.share-links.store', $this->project), [
        'show_revenue' => false,
        'show_breakdowns' => true,
        'expires_at' => '2099-03-10',
    ]);

    expect(ShareLink::withoutGlobalScopes()->sole()->expires_at)->toBe('2099-03-10 14:59:59');

    $this->actingAs($this->owner)
        ->get(route('projects.show', $this->project))
        ->assertInertia(fn (Assert $page): Assert => $page->where('shareLinks.0.expires_on', '2099-03-10'));
});

test('a viewer cannot create or revoke share links', function (): void {
    $viewer = User::factory()->create();
    $this->team->users()->attach($viewer, ['role' => 'viewer']);
    $viewer->switchTeam($this->team);
    $share = shareFor($this->project);

    $this->actingAs($viewer)
        ->post(route('projects.share-links.store', $this->project), ['show_revenue' => false, 'show_breakdowns' => true])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->delete(route('share-links.destroy', $share))
        ->assertForbidden();

    expect(ShareLink::withoutGlobalScopes()->count())->toBe(1);
});

test('a member of another team cannot revoke a share link', function (): void {
    $share = shareFor($this->project);

    $this->actingAs(foreignTeamUser())
        ->delete(route('share-links.destroy', $share))
        ->assertNotFound();

    expect($share->fresh())->not->toBeNull();
});

test('revoking a share link makes it unreachable', function (): void {
    $share = shareFor($this->project);

    $this->actingAs($this->owner)
        ->delete(route('share-links.destroy', $share))
        ->assertRedirect();

    auth()->forgetGuards();

    $this->get(route('share-links.show', $share->token))->assertNotFound();
});

test('a guest sees the shared dashboard without revenue by default', function (): void {
    $share = shareFor($this->project);

    $this->get(route('share-links.show', $share->token))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertInertia(fn (Assert $page): Assert => $page
            ->component('ShareLinks/Show')
            ->where('project.name', $this->project->name)
            ->where('project.usage', Project::USAGE_VISITORS | Project::USAGE_USERS)
            ->missing('project.id')
            ->missing('project.uuid')
            ->where('filters.preset', 'last_30_days')
            ->where('stats', fn ($stats): bool => collect($stats)->every(fn (array $stat): bool => ! array_key_exists('pd_net', $stat) && ! array_key_exists('lt_pu', $stat) && array_key_exists('pd_visitor', $stat)))
            ->where('mrrSeries', null)
            ->missing('statsPrev')
            ->has('topLists.track_referer')
        );
});

test('revenue is included when the link allows it', function (): void {
    $share = shareFor($this->project, ['show_revenue' => true]);

    $this->get(route('share-links.show', $share->token))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('project.usage', $this->project->usage)
            ->where('stats', fn ($stats): bool => collect($stats)->every(fn (array $stat): bool => array_key_exists('pd_net', $stat)))
        );
});

test('top lists are omitted when the link hides them', function (): void {
    $share = shareFor($this->project, ['show_breakdowns' => false]);

    $this->get(route('share-links.show', $share->token))
        ->assertInertia(fn (Assert $page): Assert => $page->where('topLists', null));
});

test('unknown and expired links are not found', function (): void {
    $expired = ShareLink::factory()->expired()->create(['project_id' => $this->project->id]);

    $this->get(route('share-links.show', $expired->token))->assertNotFound();
    $this->get('/share/'.str_repeat('a', 40))->assertNotFound();
});

test('a malformed preset falls back to the default range', function (): void {
    $share = shareFor($this->project);

    $this->get(route('share-links.show', $share->token).'?preset[]=last_7_days')
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page->where('filters.preset', 'last_30_days'));
});

test('an unsupported preset falls back to the default range', function (): void {
    $share = shareFor($this->project);

    $this->get(route('share-links.show', ['token' => $share->token, 'preset' => 'all_time']))
        ->assertInertia(fn (Assert $page): Assert => $page->where('filters.preset', 'last_30_days'));

    $this->get(route('share-links.show', ['token' => $share->token, 'preset' => 'last_7_days']))
        ->assertInertia(fn (Assert $page): Assert => $page->where('filters.preset', 'last_7_days'));
});

test('a visitor logged into another team sees the shared project data', function (): void {
    // The time setter converts into the team timezone of the authenticated user.
    $this->team->update(['timezone' => 'Europe/Berlin']);
    auth()->setUser($this->owner);
    StatsVisitor::factory()->count(3)->create([
        'team_id' => $this->team->id,
        'project_id' => $this->project->id,
        'time' => now()->subDays(2),
    ]);
    auth()->forgetGuards();
    $share = shareFor($this->project);

    $this->actingAs(foreignTeamUser())
        ->get(route('share-links.show', $share->token))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('stats', fn ($stats): bool => collect($stats)->sum('pd_visitor') === 3)
        );
});

test('the project page lists share links only for members who may update the project', function (): void {
    $share = shareFor($this->project);

    $this->actingAs($this->owner)
        ->get(route('projects.show', $this->project))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('shareLinks.0.uuid', $share->uuid)
            ->where('shareLinks.0.url', route('share-links.show', $share->token))
            ->missing('shareLinks.0.token')
        );
});
