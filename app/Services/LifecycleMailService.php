<?php

namespace App\Services;

use App\Jobs\SendLifecycleMail;
use App\Models\LifecycleMail;
use App\Models\Team;
use App\Models\User;
use App\Notifications\Lifecycle\DataStoppedNotification;
use App\Notifications\Lifecycle\HappyPathFeedbackNotification;
use App\Notifications\Lifecycle\InactiveCaseStudyNotification;
use App\Notifications\Lifecycle\InactiveHelpNotification;
use App\Notifications\Lifecycle\InstallationReminderNotification;
use App\Notifications\Lifecycle\LifecycleNotification;
use App\Notifications\Lifecycle\NoDataFeedbackNotification;
use App\Notifications\Lifecycle\SelfHostedShareNotification;
use App\Notifications\Lifecycle\SetupReminderNotification;
use App\Notifications\Lifecycle\UpgradeOfferNotification;
use App\Notifications\Lifecycle\WinBackNotification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;
use Throwable;

class LifecycleMailService
{
    /**
     * Without a gap a team can match several mails at once (above all on the first
     * run), and the owner would get them all on the same day.
     */
    private const int DAYS_BETWEEN_MAILS = 3;

    private const int MINUTES_BEFORE_CLICKS_COUNT = 2;

    /**
     * Ordered by priority: when several mails are due, the first one wins.
     *
     * @var list<class-string<LifecycleNotification>>
     */
    public const array MAILS = [
        SetupReminderNotification::class,
        InstallationReminderNotification::class,
        NoDataFeedbackNotification::class,
        DataStoppedNotification::class,
        InactiveCaseStudyNotification::class,
        InactiveHelpNotification::class,
        WinBackNotification::class,
        UpgradeOfferNotification::class,
        HappyPathFeedbackNotification::class,
        SelfHostedShareNotification::class,
    ];

    /**
     * @return LazyCollection<int, array{mail: class-string<LifecycleNotification>, team: Team, owner: User}>
     */
    public function due(bool $selfHosted = false): LazyCollection
    {
        return LazyCollection::make(function () use ($selfHosted) {
            foreach (self::MAILS as $mail) {
                if ($mail::forSelfHosted() !== $selfHosted) {
                    continue;
                }

                foreach ($this->dueTeams($mail) as $team) {
                    if ($team->owner instanceof User && (new $mail($team->owner, $team))->shouldSend()) {
                        yield ['mail' => $mail, 'team' => $team, 'owner' => $team->owner];
                    }
                }
            }
        });
    }

    /**
     * @return int number of queued mails
     */
    public function send(bool $selfHosted = false): int
    {
        $queued = 0;

        foreach ($this->due($selfHosted) as ['mail' => $mail, 'team' => $team]) {
            // Claiming the row first means a second run can never send the same mail twice.
            // The claim stays when the job fails for good: a lost mail is better than one resent every day.
            $record = $team->lifecycleMails()->createOrFirst(['mail' => $mail::key()], ['sent_at' => now()]);

            if (! $record->wasRecentlyCreated) {
                continue;
            }

            try {
                dispatch(new SendLifecycleMail($mail, $record->id));
                $queued++;
            } catch (Throwable $exception) {
                // Nothing left yet, so the next run may claim and queue it again.
                $record->delete();
                report($exception);
            }
        }

        return $queued;
    }

    /**
     * Link scanners of mail providers open links right after delivery, often with a
     * browser user agent, so clicks in the first minutes do not count either. Only
     * the first click counts, the column is not a counter.
     */
    public function recordClick(string $uuid, ?string $userAgent): void
    {
        if (BotDetectionService::isBot($userAgent)) {
            return;
        }

        // A query update: no team scope (the signed link is the authorization, a signed-in
        // admin of another team must still count) and no saving hook rewriting team_id.
        LifecycleMail::withoutGlobalScope('team')
            ->where('uuid', $uuid)
            ->where('sent_at', '<', now()->subMinutes(self::MINUTES_BEFORE_CLICKS_COUNT))
            ->whereNull('clicked_at')
            ->update(['clicked_at' => now()]);
    }

    public function optOut(User $user, ?string $mailUuid): void
    {
        if ($user->lifecycle_mails_opted_out_at !== null) {
            return;
        }

        $user->touch('lifecycle_mails_opted_out_at');

        if ($mailUuid !== null) {
            LifecycleMail::withoutGlobalScope('team')
                ->where('uuid', $mailUuid)
                ->whereHas('team', fn (Builder $query): Builder => $query->whereBelongsTo($user, 'owner'))
                ->update(['unsubscribed_at' => now()]);
        }
    }

    /**
     * @return list<array{key: string, goal: string, sent: int, clicked: int, converted: int, unsubscribed: int}>
     */
    public function stats(): array
    {
        $stats = [];

        foreach (self::MAILS as $mail) {
            // Across all teams: the admin's own team must not narrow it down.
            $sent = LifecycleMail::withoutGlobalScope('team')->where('mail', $mail::key());

            $stats[] = [
                'key' => $mail::key(),
                'goal' => $mail::goal()->title(),
                'sent' => $sent->clone()->count(),
                'clicked' => $sent->clone()->whereNotNull('clicked_at')->count(),
                'converted' => $mail::goal()->reached($sent->clone())->count(),
                'unsubscribed' => $sent->clone()->whereNotNull('unsubscribed_at')->count(),
            ];
        }

        return $stats;
    }

    /**
     * @param  class-string<LifecycleNotification>  $mail
     * @return LazyCollection<int, Team>
     */
    private function dueTeams(string $mail): LazyCollection
    {
        return $mail::audience()
            ->whereDoesntHave('lifecycleMails', fn (Builder $query): Builder => $query->where('mail', $mail::key()))
            // Per owner, not per team: every mail lands in the same inbox.
            ->whereDoesntHave('owner.ownedTeams.lifecycleMails', fn (Builder $query): Builder => $query
                ->where('sent_at', '>', now()->subDays(self::DAYS_BETWEEN_MAILS)))
            // A soft-deleted owner drops out here, the relation applies the SoftDeletes scope.
            ->whereHas('owner', fn (Builder $query): Builder => $query
                ->whereNotNull('email_verified_at')
                ->whereNull('lifecycle_mails_opted_out_at'))
            ->with('owner')
            // lazyById, not each: sending adds lifecycle_mails rows, so offset paging
            // would skip teams once they drop out of the filtered result.
            ->lazyById();
    }
}
