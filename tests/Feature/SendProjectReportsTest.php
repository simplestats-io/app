<?php

use App\Enums\UserNotificationFrequency;
use App\Enums\UserNotificationType;
use App\Helpers\AppHelper;
use App\Jobs\SendProjectReport;
use App\Models\Project;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\ProjectReportNotification;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    Notification::fake();

    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->member = User::factory()->create();
    $this->owner->currentTeam->update(['timezone' => 'Europe/Berlin']);
    $this->project = Project::factory()->create(['team_id' => $this->owner->currentTeam->id]);
    $this->owner->currentTeam->users()->attach($this->member, ['role' => 'editor']);

    foreach ([$this->owner, $this->member] as $user) {
        $this->project->userNotifications()->updateOrCreate([
            'user_id' => $user->id,
            'type' => UserNotificationType::PROJECT_REPORT->value,
        ], [
            'frequency' => UserNotificationFrequency::DAILY,
            'settings' => ['tracking' => ['visitors' => true], 'types' => []],
        ]);
    }
});

function reportNotificationOf(object $test, User $user): UserNotification
{
    return $test->project->userNotifications()->where('user_id', $user->id)->where('type', UserNotificationType::PROJECT_REPORT->value)->sole();
}

/**
 * Runs the queued report like a worker whose previous job left another team's auth, context and timezone behind.
 */
function runReportInForeignWorker(SendProjectReport $job): User
{
    $foreignOwner = User::factory()->withPersonalTeam()->create();
    $foreignOwner->currentTeam->update(['timezone' => 'America/New_York']);
    Context::add('team_id', $foreignOwner->currentTeam->id);
    auth()->setUser($foreignOwner);
    config(['app.timezone' => 'America/New_York']);
    date_default_timezone_set('America/New_York');

    unserialize(serialize($job))->handle();

    return $foreignOwner;
}

test('reports skip notifications of soft-deleted users and still reach the others', function (): void {
    $this->owner->delete();

    $this->artisan('app:send-project-reports')->assertSuccessful();

    Notification::assertSentTo($this->member, ProjectReportNotification::class);
    Notification::assertNotSentTo($this->owner, ProjectReportNotification::class);
});

test('the command queues one report job per recipient instead of sending in its loop', function (): void {
    Queue::fake([SendProjectReport::class]);

    $this->artisan('app:send-project-reports')->assertSuccessful();
    $this->artisan('app:send-project-reports', ['--force' => true])->assertSuccessful();

    // Unique per report: the forced second run cannot queue a report that still waits.
    Queue::assertPushed(SendProjectReport::class, 2);
    Notification::assertNothingSent();
});

test('a member gets the report in the project team context from a worker with a stale context', function (): void {
    Queue::fake([SendProjectReport::class]);
    // Real sending (array mailer): the report must render its stats inside the job.
    Notification::swap(new ChannelManager(app()));
    $memberTeam = User::factory()->withPersonalTeam()->create()->currentTeam;
    $memberTeam->update(['timezone' => 'Asia/Tokyo']);
    $this->member->forceFill(['current_team_id' => $memberTeam->id])->save();

    $this->artisan('app:send-project-reports')->assertSuccessful();
    $job = Queue::pushed(SendProjectReport::class, fn (SendProjectReport $job): bool => $job->userNotificationId === reportNotificationOf($this, $this->member)->id)->sole();

    $sending = null;
    Event::listen(NotificationSending::class, function (NotificationSending $event) use (&$sending): void {
        $sending = ['team' => AppHelper::getTeamId(), 'timezone' => date_default_timezone_get(), 'project' => $event->notification->notification->notifiable->id];
    });

    $foreignOwner = runReportInForeignWorker($job);

    expect($sending)->toBe(['team' => $this->project->team_id, 'timezone' => 'Europe/Berlin', 'project' => $this->project->id])
        ->and(reportNotificationOf($this, $this->member)->sent_at)->not->toBeNull()
        // The worker is left as it was for its next job.
        ->and(AppHelper::getTeamId())->toBe($foreignOwner->currentTeam->id)
        ->and(auth()->user()->is($foreignOwner))->toBeTrue()
        ->and(date_default_timezone_get())->toBe('America/New_York');
});

test('a failing report keeps sent_at empty so the next scheduler run sends it again', function (): void {
    Queue::fake([SendProjectReport::class]);
    $this->artisan('app:send-project-reports')->assertSuccessful();
    $job = Queue::pushed(SendProjectReport::class)->first();

    Notification::shouldReceive('send')->andThrow(new RuntimeException('SMTP down'));

    expect(fn (): User => runReportInForeignWorker($job))->toThrow(RuntimeException::class)
        ->and(UserNotification::find($job->userNotificationId)->sent_at)->toBeNull()
        ->and(date_default_timezone_get())->toBe('America/New_York')
        ->and($job->tries)->toBe(3);
});

test('the manual trigger queues the report', function (): void {
    Queue::fake([SendProjectReport::class]);

    $this->actingAs($this->owner)
        ->post(route('notifications.trigger', reportNotificationOf($this, $this->owner)))
        ->assertRedirect();

    Queue::assertPushed(SendProjectReport::class, fn (SendProjectReport $job): bool => $job->userNotificationId === reportNotificationOf($this, $this->owner)->id);
});

test('a queued report is dropped when it was already sent, disabled or the recipient lost access meanwhile', function (string $change): void {
    Queue::fake([SendProjectReport::class]);
    $this->artisan('app:send-project-reports')->assertSuccessful();
    $job = Queue::pushed(SendProjectReport::class, fn (SendProjectReport $job): bool => $job->userNotificationId === reportNotificationOf($this, $this->owner)->id)->sole();
    $userNotification = reportNotificationOf($this, $this->owner);

    match ($change) {
        'sent by an older copy' => $userNotification->update(['sent_at' => $job->time]),
        'disabled' => $userNotification->update(['frequency' => UserNotificationFrequency::DISABLED]),
        'no access' => $this->project->update(['team_id' => User::factory()->withPersonalTeam()->create()->currentTeam->id]),
    };

    runReportInForeignWorker($job);

    Notification::assertNothingSent();
})->with(['sent by an older copy', 'disabled', 'no access']);

test('the manual trigger sends again within a period that is already sent', function (): void {
    reportNotificationOf($this, $this->owner)->update(['sent_at' => now()]);

    $this->actingAs($this->owner)->post(route('notifications.trigger', reportNotificationOf($this, $this->owner)));

    Notification::assertSentTo($this->owner, ProjectReportNotification::class);
});
