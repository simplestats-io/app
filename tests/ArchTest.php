<?php

use App\Concerns\RetriesDelivery;
use App\Concerns\RetriesIngest;
use App\Http\Controllers\UserProfileController;
use App\Jobs\BaseStatsTrack;
use App\Jobs\QueuedVerifyEmailJob;
use App\Jobs\ResolvePendingStatsViews;
use App\Jobs\SendAnnouncementToUser;
use App\Jobs\SendLifecycleMail;
use App\Jobs\SendProjectAlert;
use App\Jobs\SendProjectReport;
use App\Mail\AnnouncementMail;
use App\Notifications\ProjectAlertPaymentNotification;
use App\Notifications\ProjectAlertRegistrationNotification;
use App\Notifications\ProjectReportNotification;
use App\Services\LifecycleMailService;
use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Http\FormRequest;

arch()->preset()->php()->ignoring('SimpleStatsIo');

// md5 only builds cache keys; UserProfileController unserializes the app's own session payloads
arch()->preset()->security()->ignoring([
    'SimpleStatsIo',
    'Database\Seeders',
    'md5',
    UserProfileController::class,
]);

arch('debugging functions are not used')
    ->expect(['dd', 'ddd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsedIn(['App', 'Database']);

arch('env() is only used inside config files')
    ->expect('env')
    ->not->toBeUsedIn(['App', 'Database']);

arch('mutable Carbon is not used')
    ->expect(Carbon::class)
    ->not->toBeUsedIn(['App', 'Database']);

arch('controllers have no private helpers')
    ->expect('App\Http\Controllers')
    ->not->toHavePrivateMethods();

arch('enums are enums')
    ->expect('App\Enums')
    ->toBeEnums();

arch('concerns are traits')
    ->expect('App\Concerns')
    ->toBeTraits();

arch('form requests extend FormRequest')
    ->expect('App\Http\Requests')
    ->toExtend(FormRequest::class);

// A mail sent inside a request or a command loop is lost on an SMTP error, or aborts the loop.
// Mails that render team-scoped data are sent by an id-only job instead (see the next tests).
$sentByQueuedJob = [
    AnnouncementMail::class,
    ProjectAlertPaymentNotification::class,
    ProjectAlertRegistrationNotification::class,
    ProjectReportNotification::class,
    'App\Notifications\Lifecycle',
];

arch('mails and notifications are queued')
    ->expect(['App\Mail', 'App\Notifications'])
    ->toImplement(ShouldQueue::class)
    ->ignoring($sentByQueuedJob);

arch('mails and notifications are retried')
    ->expect(['App\Mail', 'App\Notifications'])
    ->toUseTrait(RetriesDelivery::class)
    ->ignoring($sentByQueuedJob);

arch('project alerts are only sent by their queued job')
    ->expect([ProjectAlertPaymentNotification::class, ProjectAlertRegistrationNotification::class])
    ->toOnlyBeUsedIn(SendProjectAlert::class);

arch('project reports are only sent by their queued job')
    ->expect(ProjectReportNotification::class)
    ->toOnlyBeUsedIn(SendProjectReport::class);

arch('announcements are only sent by their queued job')
    ->expect(AnnouncementMail::class)
    ->toOnlyBeUsedIn(SendAnnouncementToUser::class);

// The service builds them to check who is due, only the job sends them.
arch('lifecycle mails are only sent by their queued job')
    ->expect('App\Notifications\Lifecycle')
    ->toOnlyBeUsedIn(['App\Notifications\Lifecycle', LifecycleMailService::class, SendLifecycleMail::class]);

it('retries the jobs that send mails', function (string $job): void {
    expect(class_uses_recursive($job))->toContain(RetriesDelivery::class)
        ->and(is_subclass_of($job, ShouldQueue::class))->toBeTrue();
})->with([QueuedVerifyEmailJob::class, SendAnnouncementToUser::class, SendLifecycleMail::class, SendProjectAlert::class, SendProjectReport::class]);

it('retries the ingest jobs with a backoff', function (string $job): void {
    expect(class_uses_recursive($job))->toContain(RetriesIngest::class)
        ->and(is_subclass_of($job, ShouldQueue::class))->toBeTrue();
})->with([BaseStatsTrack::class, ResolvePendingStatsViews::class]);
