<?php

use App\Enums\UserNotificationType;
use App\Jobs\SendProjectAlert;
use App\Models\Project;
use App\Models\StatsPayment;
use App\Models\StatsUser;
use App\Models\User;
use App\Notifications\ProjectAlertPaymentNotification;
use App\Notifications\ProjectAlertRegistrationNotification;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Notification::fake();
    Queue::fake([SendProjectAlert::class]);

    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->team = $this->owner->currentTeam;
    $this->team->update(['timezone' => 'Europe/Berlin', 'currency' => 'EUR']);
    $this->project = Project::factory()->create(['team_id' => $this->team->id]);
    $this->project->userNotifications()->updateOrCreate(
        ['user_id' => $this->owner->id, 'type' => UserNotificationType::PROJECT_ALERT->value],
        ['settings' => ['tracking' => ['payments' => true, 'registrations' => true]]],
    );

    auth()->setUser($this->owner);
    $this->statsUser = StatsUser::factory()->create(['team_id' => $this->team->id, 'project_id' => $this->project->id]);
    $this->statsPayment = StatsPayment::factory()->create([
        'team_id' => $this->team->id,
        'project_id' => $this->project->id,
        'stats_user_id' => $this->statsUser->id,
        'time' => now(),
    ]);
    auth()->forgetGuards();
});

/**
 * Runs the queued alert like a worker that handled another team's job before.
 */
function runAlertInForeignWorker(SendProjectAlert $job): void
{
    $otherOwner = User::factory()->withPersonalTeam()->create();
    $otherProject = Project::factory()->create(['team_id' => $otherOwner->currentTeam->id]);
    Context::add('team_id', $otherOwner->currentTeam->id);
    auth()->setUser($otherProject);

    unserialize(serialize($job))->handle();
}

it('queues the alerts instead of sending them inside the ingest job', function (): void {
    $this->statsPayment->sendPaymentAlerts();
    $this->statsUser->sendRegistrationAlerts();

    Queue::assertPushed(SendProjectAlert::class, 2);
    Notification::assertNothingSent();
});

it('sends the payment alert from a worker with a stale team context', function (): void {
    $this->statsPayment->sendPaymentAlerts();

    runAlertInForeignWorker(Queue::pushed(SendProjectAlert::class)->sole());

    // The factory keeps an integer id in memory, the database returns the string column.
    Notification::assertSentTo($this->owner, ProjectAlertPaymentNotification::class, fn (ProjectAlertPaymentNotification $alert): bool => $alert->statsPayment->id === (string) $this->statsPayment->id && $alert->isFirstPayment);
});

it('sends the registration alert from a worker with a stale team context', function (): void {
    $this->statsUser->sendRegistrationAlerts();

    runAlertInForeignWorker(Queue::pushed(SendProjectAlert::class)->sole());

    Notification::assertSentTo($this->owner, ProjectAlertRegistrationNotification::class, fn (ProjectAlertRegistrationNotification $alert): bool => $alert->statsUser->id === (string) $this->statsUser->id);
});

it('sends nothing when the payment was refunded before the alert ran', function (): void {
    $this->statsPayment->sendPaymentAlerts();
    auth()->setUser($this->owner);
    $this->statsPayment->delete();

    runAlertInForeignWorker(Queue::pushed(SendProjectAlert::class)->sole());

    Notification::assertNothingSent();
});
