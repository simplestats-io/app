<?php

namespace App\Jobs;

use App\Models\Project;
use App\Models\StatsPayment;
use App\Models\StatsUser;
use App\Models\UserNotification;
use App\Notifications\ProjectAlertPaymentNotification;
use App\Notifications\ProjectAlertRegistrationNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Context;

/**
 * Keeps a failing mail from failing the ingest job, whose retry would no longer see the row as new.
 *
 * Holds ids instead of models: restoring a stats model in the worker runs its team scope before any
 * team context exists (or with a stale one of the worker's previous job), and its primary key is
 * (id, project_id), which SerializesModels cannot restore.
 */
class SendProjectAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @var class-string<StatsPayment|StatsUser> */
    public string $statsClass;

    public string $statsId;

    public int $projectId;

    public int $userNotificationId;

    public function __construct(StatsPayment|StatsUser $stats, UserNotification $userNotification, public bool $isFirst)
    {
        $this->statsClass = $stats::class;
        $this->statsId = $stats->id;
        $this->projectId = $stats->project_id;
        $this->userNotificationId = $userNotification->id;

        // handle() leaves the project's auth and timezone behind, like the ingest jobs, so it stays on their workers.
        $this->onQueue('ingest');
    }

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['project-alert', 'Project:'.$this->projectId];
    }

    public function handle(): void
    {
        $project = Project::withoutGlobalScopes()->find($this->projectId);
        $userNotification = UserNotification::with('user')->find($this->userNotificationId);

        if ($project === null || $userNotification?->user === null) {
            return;
        }

        // Like the ingest job: the mail renders amounts and times in the project's team context.
        Context::add('team_id', $project->team_id);
        auth()->setUser($project);

        // A payment refunded in the meantime is deleted and needs no alert anymore.
        $stats = $this->statsClass::whereBelongsTo($project)->find($this->statsId);

        if ($stats === null) {
            return;
        }

        $userNotification->user->notify($stats instanceof StatsPayment
            ? new ProjectAlertPaymentNotification($stats, $userNotification, $this->isFirst)
            : new ProjectAlertRegistrationNotification($stats, $userNotification, $this->isFirst));
    }
}
