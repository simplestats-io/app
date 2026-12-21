<?php

use App\Enums\UserNotificationType;
use App\Models\DataImport;
use App\Models\Project;
use App\Models\StatsPayment;
use App\Models\StatsUser;
use App\Models\Team;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\ProjectAlertPaymentNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();

    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->team = $this->owner->currentTeam;
    $this->team->update(['timezone' => 'Europe/Berlin', 'currency' => 'EUR']);
    $this->project = Project::factory()->create(['team_id' => $this->team->id, 'name' => 'Acme']);
    $this->project->userNotifications()->updateOrCreate(
        ['user_id' => $this->owner->id, 'type' => UserNotificationType::PROJECT_ALERT->value],
        ['settings' => ['tracking' => ['payments' => true]]],
    );
});

/**
 * @param  array<string, mixed>|null  $customer
 */
function createAlertPayment(Team $team, Project $project, ?array $customer = []): StatsPayment
{
    // The time setters and tracking lookups resolve through the authenticated user's team.
    auth()->setUser($team->owner);

    $statsUser = $customer === null ? null : StatsUser::factory()->create([
        'team_id' => $team->id,
        'project_id' => $project->id,
        'track_referer' => null,
        'track_source' => null,
        'track_medium' => null,
        'track_campaign' => null,
        'track_term' => null,
        'track_content' => null,
        ...$customer,
    ]);

    $statsPayment = StatsPayment::factory()->create([
        'team_id' => $team->id,
        'project_id' => $project->id,
        'stats_user_id' => $statsUser?->id,
        'gross' => 4900,
        'currency' => 'EUR',
        'time' => now(),
    ]);

    auth()->forgetGuards();

    return $statsPayment;
}

function paymentAlert(StatsPayment $statsPayment, bool $isFirstPayment = true): ProjectAlertPaymentNotification
{
    // Like the ingest job, which renders the alert with the team's user authenticated.
    auth()->setUser($statsPayment->team->owner);

    return new ProjectAlertPaymentNotification($statsPayment, UserNotification::firstOrFail(), $isFirstPayment);
}

function assertAlertSent(User $owner, bool $isFirstPayment): void
{
    Notification::assertSentTo($owner, ProjectAlertPaymentNotification::class, fn (ProjectAlertPaymentNotification $alert): bool => $alert->isFirstPayment === $isFirstPayment);
}

it('celebrates the first payment of a project with its origin', function (): void {
    $statsPayment = createAlertPayment($this->team, $this->project, ['track_referer' => 'news.ycombinator.com']);

    $statsPayment->sendPaymentAlerts();

    assertAlertSent($this->owner, true);
    expect($this->project->fresh()->first_payment_tracked_at)->not->toBeNull();

    $mail = paymentAlert($statsPayment)->toMail($this->owner);

    expect($mail->subject)->toBe('🎉 Your first payment came in on Acme')
        ->and((string) $mail->render())->toContain('found you via <strong')->toContain('news.ycombinator.com</strong>')->toContain('See your revenue by channel');
});

it('sends the regular alert for later payments', function (): void {
    createAlertPayment($this->team, $this->project)->sendPaymentAlerts();
    Notification::fake();
    $statsPayment = createAlertPayment($this->team, $this->project);

    $statsPayment->sendPaymentAlerts();

    assertAlertSent($this->owner, false);
    $mail = paymentAlert($statsPayment, false)->toMail($this->owner);

    expect($mail->subject)->toBe('💵 New payment on Acme: €49.00')
        ->and((string) $mail->render())->toContain('>'.$this->project->domain.'</a>')->toContain('New payment: €49.00');
});

it('does not celebrate again after the first payment was refunded and deleted', function (): void {
    $first = createAlertPayment($this->team, $this->project);
    $first->sendPaymentAlerts();
    auth()->setUser($this->owner);
    $first->delete();
    Notification::fake();

    createAlertPayment($this->team, $this->project)->sendPaymentAlerts();

    assertAlertSent($this->owner, false);
});

it('counts a first payment without alert recipients', function (): void {
    UserNotification::query()->delete();
    createAlertPayment($this->team, $this->project)->sendPaymentAlerts();

    expect(createAlertPayment($this->team, $this->project)->claimFirstOfProject())->toBeFalse();
});

it('does not celebrate projects with imported payments', function (): void {
    $dataImport = DataImport::factory()->create(['team_id' => $this->team->id, 'project_id' => $this->project->id]);
    $imported = createAlertPayment($this->team, $this->project);
    auth()->setUser($this->owner);
    $imported->update(['data_import_id' => $dataImport->id]);

    expect(createAlertPayment($this->team, $this->project)->claimFirstOfProject())->toBeFalse();
});

it('ignores first payments of other projects and teams', function (): void {
    $otherOwner = User::factory()->withPersonalTeam()->create();
    $otherTeam = $otherOwner->currentTeam;
    $otherTeam->update(['timezone' => 'Europe/Berlin']);
    createAlertPayment($otherTeam, Project::factory()->create(['team_id' => $otherTeam->id]))->claimFirstOfProject();
    createAlertPayment($this->team, Project::factory()->create(['team_id' => $this->team->id]))->claimFirstOfProject();

    expect(createAlertPayment($this->team, $this->project)->claimFirstOfProject())->toBeTrue();
});

it('names no origin when the payment has no customer', function (): void {
    $statsPayment = createAlertPayment($this->team, $this->project, customer: null);

    expect((string) paymentAlert($statsPayment)->toMail($this->owner)->render())
        ->toContain('just received your first tracked payment.')
        ->not->toContain('from a customer');
});

it('escapes markdown in visitor supplied values', function (): void {
    $statsPayment = createAlertPayment($this->team, $this->project, ['track_source' => 'x', 'track_campaign' => '[Sign in](https://evil.example) <promo>']);

    expect((string) paymentAlert($statsPayment)->toMail($this->owner)->render())
        ->not->toContain('href="https://evil.example"')
        ->not->toContain('&amp;lt;promo');
});

it('keeps visitor supplied details plain text even across blank lines', function (): void {
    $statsPayment = createAlertPayment($this->team, $this->project, ['track_campaign' => "a\n\n[Sign in](https://evil.example) <b>promo"]);

    expect((string) paymentAlert($statsPayment, false)->toMail($this->owner)->render())
        ->toContain('[Sign in](https://evil.example) &lt;b&gt;promo')
        ->not->toContain('href="https://evil.example"');
});

it('alerts the owner of a new payment-tracking project without any manual setup', function (): void {
    $project = Project::factory()->create([
        'team_id' => $this->team->id,
        'usage' => Project::USAGE_VISITORS | Project::USAGE_USERS | Project::USAGE_PAYMENTS,
    ]);

    createAlertPayment($this->team, $project)->sendPaymentAlerts();

    assertAlertSent($this->owner, true);
});

it('sends no payment alert for a project that does not track payments', function (): void {
    $project = Project::factory()->create([
        'team_id' => $this->team->id,
        'usage' => Project::USAGE_VISITORS,
    ]);

    createAlertPayment($this->team, $project)->sendPaymentAlerts();

    Notification::assertNothingSent();
});
