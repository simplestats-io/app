<?php

use App\Jobs\SendLifecycleMail;
use App\Models\Project;
use App\Models\StatsVisitor;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Lifecycle\DataStoppedNotification;
use App\Notifications\Lifecycle\HappyPathFeedbackNotification;
use App\Notifications\Lifecycle\InactiveCaseStudyNotification;
use App\Notifications\Lifecycle\InactiveHelpNotification;
use App\Notifications\Lifecycle\InstallationReminderNotification;
use App\Notifications\Lifecycle\NoDataFeedbackNotification;
use App\Notifications\Lifecycle\SetupReminderNotification;
use App\Notifications\Lifecycle\UpgradeOfferNotification;
use App\Notifications\Lifecycle\WinBackNotification;
use App\Services\SubscriptionService;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    Notification::fake();
    config(['mail.win_back_discount.code' => 'TESTCODE', 'app.plan_auto_max_users' => []]);

    $this->owner = User::factory()->withPersonalTeam()->create();
    $this->team = $this->owner->currentTeam;
});

function createReminderProjectAgo(object $test, int $hours): Project
{
    return Project::factory()->create([
        'team_id' => $test->team->id,
        'created_at' => now()->subHours($hours),
    ]);
}

function ageReminderTeam(object $test, int $hours): void
{
    $test->team->forceFill(['created_at' => now()->subHours($hours)])->save();
}

function lastLoginDaysAgo(object $test, int $days): void
{
    // Old enough for the onboarding mails to be over, they would otherwise win the slot.
    ageReminderTeam($test, 24 * 400);
    $test->team->update(['events_count_overall' => 100]);
    $test->owner->forceFill(['last_login_at' => now()->subDays($days)])->save();
}

function createVisitorDaysAgo(Team $team, Project $project, int $days): void
{
    // The time setter converts into the team timezone of the authenticated user.
    $team->update(['timezone' => 'Europe/Berlin']);
    auth()->setUser($team->owner);
    StatsVisitor::factory()->create(['team_id' => $team->id, 'project_id' => $project->id, 'time' => now()->subDays($days)]);
    auth()->forgetGuards();
}

it('reminds the owner once when the project never sent data after three days', function (): void {
    $project = createReminderProjectAgo($this, 24 * 4);

    $this->artisan('app:send-lifecycle-mails')->assertSuccessful();
    $this->artisan('app:send-lifecycle-mails')->assertSuccessful();

    Notification::assertSentToTimes($this->owner, InstallationReminderNotification::class, 1);
    Notification::assertSentTo(
        $this->owner,
        InstallationReminderNotification::class,
        fn (InstallationReminderNotification $notification): bool => $notification->project()->is($project),
    );
    expect($this->team->lifecycleMails()->pluck('mail')->all())->toBe(['installation_reminder']);
});

it('queues the claimed mail once and sends it from a worker with a stale team context', function (): void {
    Queue::fake([SendLifecycleMail::class]);
    $project = createReminderProjectAgo($this, 24 * 4);

    $this->artisan('app:send-lifecycle-mails')->expectsOutput('Queued 1 lifecycle mail(s).')->assertSuccessful();
    $this->artisan('app:send-lifecycle-mails')->expectsOutput('Queued 0 lifecycle mail(s).')->assertSuccessful();
    $job = Queue::pushed(SendLifecycleMail::class)->sole();

    // Real sending: the mail looks up the team's projects while it renders.
    Notification::swap(new ChannelManager(app()));
    $renderedProject = null;
    Event::listen(NotificationSending::class, function (NotificationSending $event) use (&$renderedProject): void {
        $renderedProject = $event->notification->project();
    });
    $foreignOwner = User::factory()->withPersonalTeam()->create();
    Context::add('team_id', $foreignOwner->personalTeam()->id);
    auth()->setUser($foreignOwner);

    unserialize(serialize($job))->handle();

    expect($renderedProject?->is($project))->toBeTrue()
        ->and($job->tries)->toBe(3)
        ->and(auth()->user()->is($foreignOwner))->toBeTrue()
        ->and(Context::get('team_id'))->toBe($foreignOwner->personalTeam()->id);
});

it('drops a queued mail when the owner opted out before it ran, the claim stays', function (): void {
    Queue::fake([SendLifecycleMail::class]);
    createReminderProjectAgo($this, 24 * 4);
    $this->artisan('app:send-lifecycle-mails')->assertSuccessful();

    $this->owner->touch('lifecycle_mails_opted_out_at');
    Queue::pushed(SendLifecycleMail::class)->sole()->handle();

    Notification::assertNothingSent();
    expect($this->team->lifecycleMails()->pluck('mail')->all())->toBe(['installation_reminder']);
});

it('releases the claim when the mail cannot be queued, so the next run tries again', function (): void {
    createReminderProjectAgo($this, 24 * 4);
    Queue::shouldReceive('connection->push')->andThrow(new RuntimeException('Redis down'));
    $this->withoutExceptionHandling();

    $this->artisan('app:send-lifecycle-mails')->expectsOutput('Queued 0 lifecycle mail(s).')->assertSuccessful();

    expect($this->team->lifecycleMails()->exists())->toBeFalse();
});

it('does not remind teams that already received data', function (): void {
    createReminderProjectAgo($this, 24 * 4);
    $this->team->update(['events_count_overall' => 5]);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNothingSent();
});

it('waits three days before reminding and skips projects older than a week', function (int $hours): void {
    createReminderProjectAgo($this, $hours);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, InstallationReminderNotification::class);
})->with([
    'two days old' => 24 * 2,
    'older than a week' => 24 * 8,
]);

it('does not mail soft-deleted, unverified or opted-out owners', function (string $state): void {
    createReminderProjectAgo($this, 24 * 4);

    match ($state) {
        'soft-deleted' => $this->owner->delete(),
        'unverified' => $this->owner->forceFill(['email_verified_at' => null])->save(),
        'opted out' => $this->owner->touch('lifecycle_mails_opted_out_at'),
    };

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNothingSent();
    expect($this->team->lifecycleMails()->exists())->toBeFalse();
})->with(['soft-deleted', 'unverified', 'opted out']);

it('links to the dashboard, names the project and carries an unsubscribe link', function (): void {
    $project = createReminderProjectAgo($this, 24 * 4);

    $mail = (new InstallationReminderNotification($this->owner, $this->team))->toMail($this->owner);

    expect($mail->actionUrl)->toBe(route('dashboard'))
        ->and(implode(' ', $mail->introLines))->toContain($project->name)
        ->and((string) $mail->viewData['footnote'])->toContain('/lifecycle-mails/opt-out/'.$this->owner->uuid)
        ->and($mail->replyTo)->toBe([]);
});

it('reminds the owner once to finish the setup when they never got past the team or project step', function (bool $hasUnnamedProject): void {
    ageReminderTeam($this, 24 * 4);

    if ($hasUnnamedProject) {
        Project::factory()->create(['team_id' => $this->team->id, 'name' => '']);
    }

    $this->artisan('app:send-lifecycle-mails')->assertSuccessful();
    $this->artisan('app:send-lifecycle-mails')->assertSuccessful();

    Notification::assertSentToTimes($this->owner, SetupReminderNotification::class, 1);
    Notification::assertNotSentTo($this->owner, InstallationReminderNotification::class);
})->with([
    'stopped at the team step' => false,
    'stopped at the project step' => true,
]);

it('does not send a setup reminder before three days or after a week', function (int $hours): void {
    ageReminderTeam($this, $hours);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, SetupReminderNotification::class);
})->with([
    'two days old' => 24 * 2,
    'older than a week' => 24 * 8,
]);

it('does not send setup or feedback mails to users who signed up to join another team', function (string $via): void {
    ageReminderTeam($this, 24 * 30);
    $otherTeam = User::factory()->withPersonalTeam()->create()->currentTeam;

    $via === 'membership'
        ? $otherTeam->users()->attach($this->owner, ['role' => 'editor'])
        : $otherTeam->teamInvitations()->create(['email' => $this->owner->email, 'role' => 'editor']);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, NoDataFeedbackNotification::class);
    Notification::assertNotSentTo($this->owner, SetupReminderNotification::class);
})->with(['membership', 'pending invitation']);

it('asks owners that never sent any data for feedback once, also long after signup', function (): void {
    ageReminderTeam($this, 24 * 400);

    $this->artisan('app:send-lifecycle-mails');
    $this->artisan('app:send-lifecycle-mails');

    Notification::assertSentToTimes($this->owner, NoDataFeedbackNotification::class, 1);
});

it('does not ask for feedback before ten days or when another owned team has data', function (int $days, bool $otherTeamHasData): void {
    ageReminderTeam($this, 24 * $days);

    if ($otherTeamHasData) {
        Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'events_count_overall' => 10]);
    }

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, NoDataFeedbackNotification::class);
})->with([
    'nine days old' => [9, false],
    'other team has data' => [30, true],
]);

it('sends the feedback question personally when a founder is configured', function (): void {
    config(['mail.founder' => ['address' => 'founder@example.com', 'name' => 'Jane']]);

    $mail = (new NoDataFeedbackNotification($this->owner, $this->team))->toMail($this->owner);

    expect($mail->replyTo)->toBe([['founder@example.com', 'Jane']])
        ->and($mail->from)->toBe([config('mail.from.address'), 'Jane from '.config('app.name')])
        ->and((string) $mail->salutation)->toContain('Jane');
});

it('tells owners once when their data stopped arriving two weeks ago', function (): void {
    $this->team->update(['events_count_overall' => 100]);
    $project = createReminderProjectAgo($this, 24 * 90);
    createVisitorDaysAgo($this->team, $project, 20);

    $this->artisan('app:send-lifecycle-mails');
    $this->artisan('app:send-lifecycle-mails');

    Notification::assertSentToTimes($this->owner, DataStoppedNotification::class, 1);
    Notification::assertSentTo(
        $this->owner,
        DataStoppedNotification::class,
        fn (DataStoppedNotification $notification): bool => $notification->lastVisitAt()->isSameDay(now()->subDays(20)),
    );
});

it('does not send the data stopped mail for recent data or long dead teams', function (int $days): void {
    $this->team->update(['events_count_overall' => 100]);
    $project = createReminderProjectAgo($this, 24 * 200);
    createVisitorDaysAgo($this->team, $project, $days);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, DataStoppedNotification::class);
})->with([
    'data three days ago' => 3,
    'quiet for 90 days' => 90,
]);

it('lists due mails without sending them in pretend mode', function (): void {
    createReminderProjectAgo($this, 24 * 4);

    $this->artisan('app:send-lifecycle-mails --pretend')
        ->expectsOutputToContain('installation_reminder')
        ->assertSuccessful();

    Notification::assertNothingSent();
    expect($this->team->lifecycleMails()->exists())->toBeFalse();
});

it('unsubscribes through the signed link with a one-click post', function (): void {
    $url = URL::signedRoute('lifecycle-mails.opt-out.create', ['user' => $this->owner]);

    $this->get($url)->assertOk()->assertSee('Unsubscribe');
    $this->post($url)->assertRedirect($url);

    expect($this->owner->fresh()->lifecycle_mails_opted_out_at)->not->toBeNull();
    $this->get($url)->assertOk()->assertSee('You are unsubscribed');
});

it('rejects unsigned opt-out links', function (): void {
    $this->post(route('lifecycle-mails.opt-out.store', ['user' => $this->owner]))->assertForbidden();

    expect($this->owner->fresh()->lifecycle_mails_opted_out_at)->toBeNull();
});

it('sends at most one lifecycle mail per team within three days', function (): void {
    ageReminderTeam($this, 24 * 30);
    createReminderProjectAgo($this, 24 * 4);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertSentToTimes($this->owner, InstallationReminderNotification::class, 1);
    Notification::assertNotSentTo($this->owner, NoDataFeedbackNotification::class);

    $this->travel(4)->days();
    $this->artisan('app:send-lifecycle-mails');

    Notification::assertSentToTimes($this->owner, NoDataFeedbackNotification::class, 1);
});

it('does not send the installation reminder after the setup reminder', function (): void {
    $this->team->lifecycleMails()->create(['mail' => SetupReminderNotification::key(), 'sent_at' => now()->subDays(4)]);
    createReminderProjectAgo($this, 24 * 4);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, InstallationReminderNotification::class);
});

it('does not send the data stopped mail to teams at their event limit', function (): void {
    $this->mock(SubscriptionService::class)->shouldReceive('hasReachedMonthlyEventLimit')->andReturnTrue();
    $this->team->update(['events_count_overall' => 100]);
    $project = createReminderProjectAgo($this, 24 * 90);
    createVisitorDaysAgo($this->team, $project, 20);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, DataStoppedNotification::class);
});

it('sends the re-engagement mail matching the login pause once', function (int $days, string $mail): void {
    lastLoginDaysAgo($this, $days);

    $this->artisan('app:send-lifecycle-mails');
    $this->artisan('app:send-lifecycle-mails');

    Notification::assertSentToTimes($this->owner, $mail, 1);
    expect($this->team->lifecycleMails()->pluck('mail')->all())->toBe([$mail::key()]);
})->with([
    'a week' => [8, InactiveCaseStudyNotification::class],
    'two weeks' => [20, InactiveHelpNotification::class],
    'a month' => [35, WinBackNotification::class],
]);

it('sends no re-engagement mail for recent logins or once the deletion warnings start', function (int $days): void {
    lastLoginDaysAgo($this, $days);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNothingSent();
})->with([
    'five days' => 5,
    'fifty days' => 50,
]);

it('sends no re-engagement mail to paying customers', function (): void {
    lastLoginDaysAgo($this, 20);
    DB::table('subscriptions')->insert([
        'billable_id' => $this->owner->id,
        'billable_type' => $this->owner->getMorphClass(),
        'type' => 'default',
        'paddle_id' => 'sub_test',
        'status' => 'active',
        'created_at' => now()->subYear(),
        'updated_at' => now()->subYear(),
    ]);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNothingSent();
});

it('skips the win-back mail without a discount code', function (): void {
    config(['mail.win_back_discount.code' => null]);
    lastLoginDaysAgo($this, 35);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNothingSent();
});

it('offers the configured discount in the win-back mail', function (): void {
    $this->skipUnlessSaas();
    config(['mail.win_back_discount' => ['code' => 'TESTCODE', 'percent' => 25, 'months' => 2]]);

    $mail = (new WinBackNotification($this->owner, $this->team))->toMail($this->owner);

    expect($mail->subject)->toStartWith('25% off')
        ->and(implode(' ', $mail->introLines))->toContain('**TESTCODE**')->toContain('first 2 months')
        ->and($mail->replyTo)->toBe([[config('mail.founder.address'), config('mail.founder.name')]]);
});

it('links the help mail to the founder calendar', function (): void {
    $mail = (new InactiveHelpNotification($this->owner, $this->team))->toMail($this->owner);

    expect(implode(' ', $mail->introLines))->toContain(config('mail.founder.calendar_url'));
});

it('sends no re-engagement mail when colleagues still use the team', function (): void {
    lastLoginDaysAgo($this, 20);
    $colleague = User::factory()->create(['last_login_at' => now()->subDay()]);
    $this->team->users()->attach($colleague, ['role' => 'editor']);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNothingSent();
});

it('sends the case study only to owners whose teams received data', function (): void {
    lastLoginDaysAgo($this, 8);
    $this->team->update(['events_count_overall' => 0]);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, InactiveCaseStudyNotification::class);
});

it('does not offer the discount to owners with a granted top plan', function (): void {
    config(['app.plan_auto_max_users' => ['', (string) $this->owner->id]]);
    lastLoginDaysAgo($this, 35);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, WinBackNotification::class);
});

it('sends no help or win-back mail while the app still sends data', function (int $days, string $mail): void {
    lastLoginDaysAgo($this, $days);
    createVisitorDaysAgo($this->team, createReminderProjectAgo($this, 24 * 400), 2);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, $mail);
})->with([
    'help' => [20, InactiveHelpNotification::class],
    'win-back' => [35, WinBackNotification::class],
]);

it('offers the upgrade once per owner when a free team hits its event limit, also without login pause', function (): void {
    $this->mock(SubscriptionService::class)->shouldReceive('hasReachedMonthlyEventLimit')->andReturnTrue();
    ageReminderTeam($this, 24 * 400);
    $this->owner->forceFill(['last_login_at' => now()])->save();
    $this->team->update(['events_count_overall' => 50_000, 'events_count_monthly' => 5_000]);
    Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false, 'events_count_overall' => 9_000, 'events_count_monthly' => 6_000]);

    $this->artisan('app:send-lifecycle-mails');
    $this->travel(4)->days();
    $this->artisan('app:send-lifecycle-mails');

    Notification::assertSentToTimes($this->owner, UpgradeOfferNotification::class, 1);
});

it('does not offer the upgrade below the limit, to paying owners or to owners with a granted plan', function (string $case): void {
    $this->mock(SubscriptionService::class)->shouldReceive('hasReachedMonthlyEventLimit')->andReturn($case !== 'below the limit');
    ageReminderTeam($this, 24 * 400);
    $this->owner->forceFill(['last_login_at' => now()])->save();
    $this->team->update(['events_count_overall' => 50_000, 'events_count_monthly' => $case === 'below the limit' ? 4_000 : 5_000]);

    match ($case) {
        'paying' => DB::table('subscriptions')->insert([
            'billable_id' => $this->owner->id,
            'billable_type' => $this->owner->getMorphClass(),
            'type' => 'default',
            'paddle_id' => 'sub_test',
            'status' => 'active',
            'created_at' => now()->subYear(),
            'updated_at' => now()->subYear(),
        ]),
        'granted plan' => config(['app.plan_auto_max_users' => [(string) $this->owner->id]]),
        default => null,
    };

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, UpgradeOfferNotification::class);
})->with(['below the limit', 'paying', 'granted plan']);

it('names the team and the discount in the upgrade offer', function (): void {
    $this->skipUnlessSaas();

    $mail = (new UpgradeOfferNotification($this->owner, $this->team))->toMail($this->owner);

    expect(implode(' ', $mail->introLines))->toContain($this->team->name)->toContain('**TESTCODE**');
});

it('sends no win-back mail to free teams at their event limit, their data is only rejected', function (): void {
    lastLoginDaysAgo($this, 35);
    $this->team->update(['events_count_monthly' => 5_000]);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, WinBackNotification::class);
});

it('keeps the three-day gap across all teams of an owner', function (): void {
    lastLoginDaysAgo($this, 35);
    $otherTeam = Team::factory()->create(['user_id' => $this->owner->id, 'personal_team' => false]);
    $otherTeam->lifecycleMails()->create(['mail' => 'data_stopped', 'sent_at' => now()->subDay()]);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNothingSent();
});

function makeHappyPathTeam(object $test, int $teamDays = 20, int $loginDays = 2, int $visitDays = 1): void
{
    ageReminderTeam($test, 24 * $teamDays);
    $test->team->update(['events_count_overall' => 100]);
    $test->owner->forceFill(['last_login_at' => now()->subDays($loginDays)])->save();
    createVisitorDaysAgo($test->team, Project::factory()->create(['team_id' => $test->team->id]), $visitDays);
}

it('asks active owners with flowing data once what convinced them, with their invite link', function (): void {
    makeHappyPathTeam($this);

    $this->artisan('app:send-lifecycle-mails');
    $this->artisan('app:send-lifecycle-mails');

    Notification::assertSentToTimes($this->owner, HappyPathFeedbackNotification::class, 1);

    $mail = (new HappyPathFeedbackNotification($this->owner, $this->team))->toMail($this->owner);

    expect(implode(' ', $mail->introLines))->toContain(route('recommendations.index'))
        ->and($mail->replyTo)->not->toBeEmpty();
});

it('does not send the happy path mail to young teams, absent owners or teams without recent data', function (int $teamDays, int $loginDays, int $visitDays): void {
    makeHappyPathTeam($this, $teamDays, $loginDays, $visitDays);

    $this->artisan('app:send-lifecycle-mails');

    Notification::assertNotSentTo($this->owner, HappyPathFeedbackNotification::class);
})->with([
    'team younger than two weeks' => [10, 2, 1],
    'no login for over a week' => [20, 9, 1],
    'no data for days' => [20, 2, 5],
]);
