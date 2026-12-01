<?php

namespace App\Console\Commands;

use App\Enums\UserNotificationFrequency;
use App\Jobs\SendProjectReport;
use App\Models\Project;
use App\Models\UserNotification;
use Illuminate\Console\Command;

class SendProjectReports extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-project-reports {project? : The ID of the project to send reports for} {--force : Bypass the already-sent check}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send stats project reports to users';

    /**
     * Execute the console command.
     */
    public function handle(): void
    {
        // avoid bugs if the command takes longer
        $stickyNow = now()->utc();
        $force = (bool) $this->option('force');

        Project::withWhereHas('userReportNotifications.user')
            ->when($this->argument('project'), fn ($query, $project) => $query->where('id', $project))
            ->with('team:id,timezone')
            ->each(function ($project) use ($stickyNow, $force): void {
                $project->userReportNotifications->each(function (UserNotification $userNotification) use ($stickyNow, $project, $force): void {
                    $tzNow = $stickyNow->copy()->setTimezone($project->team->timezone ?? config('app.timezone'));

                    $alreadySent = ! $force && $userNotification->reportSentInPeriodOf($tzNow);

                    $shouldSend = ! $alreadySent && match ($userNotification->frequency) {
                        UserNotificationFrequency::DAILY => true,
                        UserNotificationFrequency::WEEKLY => $tzNow->isMonday(),
                        UserNotificationFrequency::MONTHLY => $tzNow->day === 1,
                        default => false,
                    };

                    // If the user has not set any tracking settings, we skip sending the notification
                    if ($shouldSend && array_filter($userNotification->settings['tracking'] ?? [])) {
                        dispatch(new SendProjectReport($userNotification->id, $tzNow, force: $force));
                    }
                });
            });
    }
}
