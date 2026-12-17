<?php

use App\Models\Project;
use App\Models\StatsVisitor;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Lifecycle\SelfHostedShareNotification;
use App\Services\RecommendationService;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();

    $this->admin = User::factory()->withPersonalTeam()->create();
    $this->admin->makeAdmin();
    $this->team = $this->admin->currentTeam;
    $this->project = Project::factory()->create(['team_id' => $this->team->id]);
});

function shareTeamAged(Team $team, int $days): void
{
    $team->forceFill(['created_at' => now()->subDays($days), 'events_count_overall' => 100])->save();
}

function shareVisitorDaysAgo(Team $team, Project $project, int $days): void
{
    // The time setter converts into the team timezone of the authenticated user.
    $team->update(['timezone' => 'Europe/Berlin']);
    auth()->setUser($team->owner);
    StatsVisitor::factory()->create(['team_id' => $team->id, 'project_id' => $project->id, 'time' => now()->subDays($days)]);
    auth()->forgetGuards();
}

it('asks the admin once to share after two weeks of flowing data', function (): void {
    shareTeamAged($this->team, 15);
    shareVisitorDaysAgo($this->team, $this->project, 1);

    $this->artisan('app:send-lifecycle-mails --self-hosted')->assertSuccessful();
    $this->artisan('app:send-lifecycle-mails --self-hosted')->assertSuccessful();

    Notification::assertSentToTimes($this->admin, SelfHostedShareNotification::class, 1);
});

it('never sends the share mail from the saas run', function (): void {
    shareTeamAged($this->team, 15);
    shareVisitorDaysAgo($this->team, $this->project, 1);

    $this->artisan('app:send-lifecycle-mails')->assertSuccessful();

    Notification::assertNotSentTo($this->admin, SelfHostedShareNotification::class);
});

it('sends no saas lifecycle mail from the self-hosted run', function (): void {
    // Old team without any data: the saas run would ask it for feedback.
    $this->team->forceFill(['created_at' => now()->subDays(30)])->save();

    $this->artisan('app:send-lifecycle-mails --self-hosted')->assertSuccessful();

    Notification::assertNothingSent();
});

it('does not ask owners of further teams, young installations or ones without recent data', function (string $case): void {
    shareTeamAged($this->team, $case === 'young' ? 10 : 15);
    shareVisitorDaysAgo($this->team, $this->project, $case === 'stale' ? 20 : 1);

    if ($case === 'client') {
        $this->admin->forceFill(['is_admin' => false])->save();
    }

    $this->artisan('app:send-lifecycle-mails --self-hosted')->assertSuccessful();

    Notification::assertNotSentTo($this->admin, SelfHostedShareNotification::class);
})->with(['client', 'young', 'stale']);

it('links to github and a prepared post on x', function (): void {
    $mail = (new SelfHostedShareNotification($this->admin, $this->team))->toMail($this->admin);

    expect($mail->actionUrl)->toBe(RecommendationService::GITHUB_URL)
        ->and(implode("\n", $mail->outroLines))->toContain('https://x.com/intent/post?');
});

it('shows the admin a dismissable share hint on self-hosted after two weeks with data', function (): void {
    config(['app.app_type' => 'default']);
    shareTeamAged($this->team, 15);

    expect(resolve(RecommendationService::class)->dashboardHint($this->admin->fresh())['type'] ?? null)->toBe('share');

    $this->actingAs($this->admin)->post(route('recommendations.hide-hint'), ['type' => 'share'])->assertRedirect();

    expect(resolve(RecommendationService::class)->dashboardHint($this->admin->fresh()))->toBeNull();
});

it('shows no share hint to other owners, young teams or on the saas', function (string $case): void {
    config(['app.app_type' => $case === 'saas' ? 'saas' : 'default']);
    shareTeamAged($this->team, $case === 'young' ? 10 : 15);

    if ($case === 'client') {
        $this->admin->forceFill(['is_admin' => false])->save();
    }

    expect(resolve(RecommendationService::class)->dashboardHint($this->admin->fresh())['type'] ?? null)->not->toBe('share');
})->with(['client', 'young', 'saas']);
