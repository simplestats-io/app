<?php

namespace App\Jobs;

use App\Concerns\RetriesDelivery;
use App\Enums\UserNotificationFrequency;
use App\Helpers\AppHelper;
use App\Models\Project;
use App\Models\UserNotification;
use App\Notifications\ProjectReportNotification;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Holds ids instead of models: the report reads team-scoped stats, and restoring models in the
 * worker would run their team scope with a missing or stale context (see SendProjectAlert).
 *
 * Unique per report, and it skips a period that is already sent, so a backlog longer than the
 * hourly scheduler cannot send a report twice. `sent_at` is only written after the mail left, so a
 * report that failed for good is picked up again by the next scheduler run of the same period.
 */
class SendProjectReport implements ShouldBeUnique, ShouldQueue
{
    use Queueable;
    use RetriesDelivery;

    public int $uniqueFor = 3600;

    // Below the 90s retry_after of the redis connection, above the 60s worker default: reports run many stats queries.
    public int $timeout = 80;

    public function __construct(public int $userNotificationId, public CarbonInterface $time, public bool $force = false) {}

    public function uniqueId(): string
    {
        return (string) $this->userNotificationId;
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['project-report', 'UserNotification:'.$this->userNotificationId];
    }

    public function handle(): void
    {
        $userNotification = UserNotification::with('user')->find($this->userNotificationId);

        if ($userNotification?->user === null || $userNotification->notifiable_type !== (new Project)->getMorphClass()) {
            return;
        }

        // The settings may have changed, or an older copy sent it, while this job waited in the queue.
        if ($userNotification->frequency === UserNotificationFrequency::DISABLED
            || ! array_filter($userNotification->settings['tracking'] ?? [])
            || (! $this->force && $userNotification->reportSentInPeriodOf($this->time))) {
            return;
        }

        $project = Project::withoutGlobalScopes()->with('team')->find($userNotification->notifiable_id);

        if ($project?->team === null || ! $userNotification->user->canAccessProject($project)) {
            return;
        }

        // Acting as the project, not the recipient: a member's current team may be another one,
        // and the stats, their cache keys and the timezone must belong to the project's team.
        AppHelper::actingForTeam($project->team_id, $project, function () use ($userNotification, $project): void {
            $userNotification->setRelation('notifiable', $project);
            $userNotification->user->notify(new ProjectReportNotification($userNotification, $this->time, $project->team));
            $userNotification->update(['sent_at' => $this->time]);
        });
    }
}
