<?php

namespace App\Console;

use App\Console\Commands\ResetEventsCounter;
use App\Console\Commands\SendProjectReports;
use App\Models\StatsViewBatch;
use App\Models\StatsViewPending;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Spatie\DeletedModels\Models\DeletedModel;
use Spatie\Health\Commands\RunHealthChecksCommand;
use Spatie\Health\Commands\ScheduleCheckHeartbeatCommand;
use Spatie\Health\Models\HealthCheckResultHistoryItem;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        if (app()->environment('demo')) {
            $schedule->command('migrate:fresh --seed')
                ->monthly()->at('6:00')
                ->before(fn () => Artisan::call('down'))
                ->after(fn () => Artisan::call('up'))
                ->withoutOverlapping();
        }

        // It is generally a good idea to avoid the timeslot between 02:00 and 03:00 at night
        // in areas where daylight saving time changes occur, as this causes sometimes a
        // double backup or (worse) no backup at all.

        if (app()->isProduction()) {
            // MINUTELY
            // Heartbeat first: after an emptied cache the check would otherwise run before the
            // first heartbeat and report "The schedule did not run yet".
            $schedule->command(ScheduleCheckHeartbeatCommand::class)->everyMinute();
            $schedule->command(RunHealthChecksCommand::class)->everyMinute();

            // HOURLY
            $schedule->command(ResetEventsCounter::class)->hourly();
            $schedule->command(SendProjectReports::class)->hourly();

            // DAILY
            if (config('backup.enabled')) {
                // clean after the run, so only the newest backup stays on the server
                $schedule->command('backup:run')->daily()->at('01:30');
                $schedule->command('backup:clean')->daily()->at('04:00');
                // backup:run only mails when it fails, not when it never runs at all
                $schedule->command('backup:monitor')->daily()->at('06:00');
            }

            $schedule->command('app:recalc-stats-starting-at')->daily()->at('01:45');
            $schedule->command('app:check-logins-and-payments-counter')->daily()->at('04:00');
            // both models live in vendor packages, so the default model:prune discovery never finds them
            $schedule->command('model:prune', ['--model' => [HealthCheckResultHistoryItem::class, DeletedModel::class]])->daily()->at('04:15');
            $schedule->command('app:sync-gsc-data')->daily()->at('04:30');

            // Self-hosted sends only the lifecycle mails meant for it, see LifecycleNotification::forSelfHosted().
            $schedule->command('app:send-lifecycle-mails', config('app.app_type') === 'saas' ? [] : ['--self-hosted'])->dailyAt('09:00')->withoutOverlapping();

            // Self-hosted runs without plans, and its operators decide on their own when an account goes away.
            if (config('app.app_type') === 'saas') {
                $schedule->command('app:check-subscription-plan-alarm')->daily()->at('3:30');
                $schedule->command('app:check-past-due-subscriptions')->daily()->at('09:00');
                $schedule->command('app:check-inactive-users')->daily()->at('03:45');
                $schedule->command('app:purge-pending-deleted-users')->daily()->at('03:50');
                $schedule->command('app:send-scheduled-announcements')->everyMinute()->withoutOverlapping();

                // Blog posts dated in the future go live at midnight without a deploy:
                // highlight their code, add them to the sitemap and render their OG image.
                $schedule->command('blog:warm-cache --missing')->dailyAt('00:05');
                $schedule->command('app:generate-sitemap')->dailyAt('00:10');
                $schedule->command('blog:generate-og-images')->dailyAt('00:15')->withoutOverlapping();
            }

            // WEEKLY
            $schedule->command('location:update')->weekly()->at('05:00');
            $schedule->command('app:update-referrer-spam-list')->weekly()->at('05:15');
        }

        $schedule->command('app:clear-old-stats-aggregations')->weekly()->at('4:00');
        $schedule->command('model:prune', ['--model' => [StatsViewBatch::class, StatsViewPending::class]])->daily()->at('04:30');
        $schedule->command('app:refresh-page-view-aggregations')->daily()->at('04:45');
        $schedule->command('passport:purge')->daily()->at('04:50');

        $schedule->command('horizon:snapshot')->everyFiveMinutes();
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
