<?php

use App\Enums\UserNotificationType;
use App\Models\DataImport;
use App\Models\Project;
use App\Models\StatsPayment;
use App\Models\StatsUser;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\ProjectAlertRegistrationNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();

    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->team = $this->owner->currentTeam;
    $this->team->update(['timezone' => 'Europe/Berlin']);
    $this->project = Project::factory()->create(['team_id' => $this->team->id, 'name' => 'Acme']);
    $this->project->userNotifications()->updateOrCreate(
        ['user_id' => $this->owner->id, 'type' => UserNotificationType::PROJECT_ALERT->value],
        ['settings' => ['tracking' => ['registrations' => true]]],
    );
});

/**
 * @param  array<string, mixed>  $attributes
 */
function createAlertRegistration(Team $team, Project $project, array $attributes = []): StatsUser
{
    // The time setters and tracking lookups resolve through the authenticated user's team.
    auth()->setUser($team->owner);

    $statsUser = StatsUser::factory()->create([
        'team_id' => $team->id,
        'project_id' => $project->id,
        'track_referer' => null,
        'track_source' => null,
        'track_medium' => null,
        'track_campaign' => null,
        'track_term' => null,
        'track_content' => null,
        'time' => now(),
        ...$attributes,
    ]);

    auth()->forgetGuards();

    return $statsUser;
}

function registrationAlert(StatsUser $statsUser, bool $isFirstRegistration = true): ProjectAlertRegistrationNotification
{
    // Like the ingest job, which renders the alert with the team's user authenticated.
    auth()->setUser($statsUser->team->owner);

    return new ProjectAlertRegistrationNotification($statsUser, UserNotification::firstOrFail(), $isFirstRegistration);
}

function assertRegistrationAlertSent(User $owner, bool $isFirstRegistration): void
{
    Notification::assertSentTo($owner, ProjectAlertRegistrationNotification::class, fn (ProjectAlertRegistrationNotification $alert): bool => $alert->isFirstRegistration === $isFirstRegistration);
}

it('celebrates the first registration of a project with its origin', function (): void {
    $statsUser = createAlertRegistration($this->team, $this->project, ['track_referer' => 'news.ycombinator.com']);

    $statsUser->sendRegistrationAlerts();

    assertRegistrationAlertSent($this->owner, true);
    expect($this->project->fresh()->first_registration_tracked_at)->not->toBeNull();

    $mail = registrationAlert($statsUser)->toMail($this->owner);

    expect($mail->subject)->toBe('🎉 Your first registration came in on Acme')
        ->and((string) $mail->render())->toContain('from someone who found you via <strong')->toContain('news.ycombinator.com</strong>')->toContain('See your signups by channel')->toContain('paying customers');
});

it('sends the regular alert for later registrations', function (): void {
    createAlertRegistration($this->team, $this->project)->sendRegistrationAlerts();
    Notification::fake();
    $statsUser = createAlertRegistration($this->team, $this->project);

    $statsUser->sendRegistrationAlerts();

    assertRegistrationAlertSent($this->owner, false);
    $mail = registrationAlert($statsUser, false)->toMail($this->owner);

    expect($mail->subject)->toBe('🎉 New registration on Acme')
        ->and((string) $mail->render())->toContain('>'.$this->project->domain.'</a>')->toContain('>New registration</h1>');
});

it('does not celebrate projects with imported users', function (): void {
    $dataImport = DataImport::factory()->create(['team_id' => $this->team->id, 'project_id' => $this->project->id]);
    createAlertRegistration($this->team, $this->project, ['data_import_id' => $dataImport->id]);

    expect(createAlertRegistration($this->team, $this->project)->claimFirstOfProject())->toBeFalse();
});

it('does not celebrate projects with imported payments', function (): void {
    $dataImport = DataImport::factory()->create(['team_id' => $this->team->id, 'project_id' => $this->project->id]);
    auth()->setUser($this->owner);
    StatsPayment::factory()->create(['team_id' => $this->team->id, 'project_id' => $this->project->id, 'stats_user_id' => null, 'data_import_id' => $dataImport->id, 'time' => now()]);

    expect(createAlertRegistration($this->team, $this->project)->claimFirstOfProject())->toBeFalse();
});

it('ignores first registrations of other projects and teams', function (): void {
    $otherOwner = User::factory()->withPersonalTeam()->create();
    $otherTeam = $otherOwner->currentTeam;
    $otherTeam->update(['timezone' => 'Europe/Berlin']);
    createAlertRegistration($otherTeam, Project::factory()->create(['team_id' => $otherTeam->id]))->claimFirstOfProject();
    createAlertRegistration($this->team, Project::factory()->create(['team_id' => $this->team->id]))->claimFirstOfProject();

    expect(createAlertRegistration($this->team, $this->project)->claimFirstOfProject())->toBeTrue();
});

it('names no origin and no payments for a registration-only project without tracking codes', function (): void {
    $this->project->update(['usage' => Project::USAGE_USERS]);
    $statsUser = createAlertRegistration($this->team, $this->project);

    expect((string) registrationAlert($statsUser)->toMail($this->owner)->render())
        ->toContain('just got your first tracked registration.')
        ->not->toContain('from someone')
        ->not->toContain('paying customers');
});
