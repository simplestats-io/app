<?php

namespace App\Notifications\Lifecycle;

use App\Enums\LifecycleMailGoal;
use App\Models\LifecycleMail;
use App\Models\Project;
use App\Models\StatsVisitor;
use App\Models\Team;
use App\Models\TeamInvitation;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\HtmlString;
use Symfony\Component\Mime\Email;

abstract class LifecycleNotification extends Notification
{
    public function __construct(
        public User $user,
        public Team $team,
        public ?LifecycleMail $record = null,
    ) {}

    /**
     * Stored per team in `lifecycle_mails`, so renaming a key sends the mail again.
     */
    abstract public static function key(): string;

    /**
     * The teams this mail is due for right now. Teams that already got it are excluded by the sender.
     *
     * @return Builder<Team>
     */
    abstract public static function audience(): Builder;

    abstract protected function compose(MailMessage $mail): MailMessage;

    public static function goal(): LifecycleMailGoal
    {
        return LifecycleMailGoal::LOGIN;
    }

    /**
     * Most mails pitch plans, discounts or the founder's help, which only make sense
     * on the SaaS. A self-hosted installation sends only the mails that opt in here.
     */
    public static function forSelfHosted(): bool
    {
        return false;
    }

    /**
     * A last check on the single team, for conditions too costly or awkward for the audience query.
     */
    public function shouldSend(): bool
    {
        return true;
    }

    /**
     * Personal mails come from the founder and invite a reply, the others are plain product mails.
     */
    public function isPersonal(): bool
    {
        return false;
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $appName = config('app.name');
        $founder = config('mail.founder');
        $optOutUrl = URL::signedRoute('lifecycle-mails.opt-out.create', array_filter([
            'user' => $this->user,
            'mail' => $this->record?->uuid,
        ]));

        $mail = $this->compose((new MailMessage)->greeting("Hi {$this->user->name},"));

        if ($mail->actionUrl) {
            $mail->actionUrl = $this->trackedUrl($mail->actionUrl);
        }

        if ($this->isPersonal()) {
            $mail->from(config('mail.from.address'), "{$founder['name']} from {$appName}")
                ->replyTo($founder['address'], $founder['name'])
                ->salutation(new HtmlString("Thanks,<br>\n".e($founder['name'])."<br>\nFounder of ".e($appName)));
        }

        return $mail
            ->markdown('notifications::email', [
                'footnote' => new HtmlString((static::forSelfHosted()
                    ? 'You get this mail because you run '.e($appName).'.'
                    : 'You get these occasional mails because you signed up for '.e($appName).'.').' <a href="'.e($optOutUrl).'" style="color: #9ca3af;">Unsubscribe</a>'),
            ])
            ->withSymfonyMessage(function (Email $message) use ($optOutUrl): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$optOutUrl}>");
                $message->getHeaders()->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            });
    }

    /**
     * Counts the click on the mail's record before redirecting, links in a preview
     * (no record yet) stay untouched.
     */
    protected function trackedUrl(string $url): string
    {
        if (! $this->record instanceof LifecycleMail) {
            return $url;
        }

        return URL::signedRoute('lifecycle-mails.click', ['lifecycleMail' => $this->record, 'url' => $url]);
    }

    /**
     * Personal teams of owners whose last login lies between the two day marks. The
     * upper mark keeps long gone accounts from getting the whole sequence at once.
     * Paying customers are left out: they may well live off reports and alerts. So are
     * owners whose teams colleagues still use, the owner just leaves the work to them.
     *
     * @return Builder<Team>
     */
    protected static function ownersInactiveBetween(int $fromDays, int $toDays): Builder
    {
        return static::withoutPayingOwners(static::withoutInvitedOwners(Team::query()
            ->where('personal_team', true)
            ->whereHas('owner', fn (Builder $query): Builder => $query
                ->whereBetween('last_login_at', [now()->subDays($toDays), now()->subDays($fromDays)])
                ->whereDoesntHave('ownedTeams.users', fn (Builder $query): Builder => $query
                    ->where('users.last_login_at', '>', now()->subDays($fromDays))))));
    }

    /**
     * @param  Builder<Team>  $query
     * @return Builder<Team>
     */
    protected static function withoutPayingOwners(Builder $query): Builder
    {
        return $query->whereHas('owner', fn (Builder $query): Builder => $query
            // Query builder: Cashier's Subscription model is missing on self-hosted builds.
            ->whereNotExists(fn (QueryBuilder $query): QueryBuilder => $query
                ->from('subscriptions')
                ->whereColumn('subscriptions.billable_id', 'users.id')
                ->where('subscriptions.billable_type', (new User)->getMorphClass())
                ->whereIn('subscriptions.status', ['active', 'trialing', 'past_due'])));
    }

    /**
     * Owners listed in PLAN_AUTO_MAX_USERS get the top plan for free, a discount means nothing to them.
     *
     * @param  Builder<Team>  $query
     * @return Builder<Team>
     */
    protected static function withoutGrantedPlans(Builder $query): Builder
    {
        $grantedUserIds = collect(Config::array('app.plan_auto_max_users'))->filter()->map(fn (string $id): int => (int) $id)->all();

        return $query->whereNotIn('teams.user_id', $grantedUserIds);
    }

    /**
     * None of the owner's teams received data within the given days. A free team at
     * its event limit still sends data, the ingest just rejects it, so no visitors
     * are stored until the counter resets.
     *
     * @param  Builder<Team>  $query
     * @return Builder<Team>
     */
    protected static function withoutDataSince(Builder $query, int $days): Builder
    {
        $freePlanEvents = static::freePlanMonthlyEvents();

        return $query->whereDoesntHave('owner.ownedTeams', fn (Builder $query): Builder => $query
            ->where(fn (Builder $query): Builder => $query
                ->whereExists(static::visitsSince($days))
                ->when($freePlanEvents !== null, fn (Builder $query): Builder => $query->orWhere('events_count_monthly', '>=', $freePlanEvents))));
    }

    protected static function freePlanMonthlyEvents(): ?int
    {
        return collect(Config::array('spark.billables.user.plans'))
            ->firstWhere('name', SubscriptionService::PLAN_FREE)['options']['Events'] ?? null;
    }

    /**
     * Every project tracks visitors, so the newest visitor tells when data last
     * arrived (index on team_id, time). `time` is in the team timezone, which the
     * day thresholds tolerate.
     *
     * @return Builder<StatsVisitor>
     */
    protected static function visitsSince(int $days): Builder
    {
        return StatsVisitor::withoutGlobalScopes()
            ->whereColumn('stats_visitors.team_id', 'teams.id')
            ->where('time', '>=', now()->subDays($days)->format('Y-m-d H:i:s'));
    }

    /**
     * Invited users get a personal team on the SaaS too, but they signed up to join
     * another team, not to set up their own. Their invitation may still be pending.
     *
     * @param  Builder<Team>  $query
     * @return Builder<Team>
     */
    protected static function withoutInvitedOwners(Builder $query): Builder
    {
        return $query
            ->whereDoesntHave('owner.teams')
            ->whereDoesntHave('owner', fn (Builder $query): Builder => $query->whereIn('email', TeamInvitation::query()->select('email')));
    }

    /**
     * The project is created unnamed by the team step and only gets its name in
     * the project step, so an unnamed project still means an unfinished setup.
     *
     * @param  Builder<Project>  $query
     * @return Builder<Project>
     */
    protected static function namedProjects(Builder $query): Builder
    {
        return $query->withoutGlobalScopes()->where('name', '<>', '');
    }
}
