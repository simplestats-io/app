<?php

namespace App\Notifications\Lifecycle;

use App\Enums\LifecycleMailGoal;
use App\Models\LifecycleMail;
use App\Models\Team;
use App\Services\SubscriptionService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent when a free team hits its monthly event limit: from then on its data is
 * rejected, so the upgrade has an obvious reason. Logins do not matter here,
 * many of these owners only read reports and alerts.
 */
class UpgradeOfferNotification extends LifecycleNotification
{
    public static function key(): string
    {
        return 'upgrade_offer';
    }

    public static function goal(): LifecycleMailGoal
    {
        return LifecycleMailGoal::SUBSCRIPTION;
    }

    /**
     * Pre-filtered by the free plan's limit, shouldSend() checks the owner's actual
     * plan. The offer goes once per owner, the plan covers all their teams.
     */
    public static function audience(): Builder
    {
        $freePlanEvents = static::freePlanMonthlyEvents();

        if ($freePlanEvents === null) {
            return Team::query()->whereRaw('false');
        }

        return static::withoutGrantedPlans(static::withoutPayingOwners(Team::query()
            ->where('events_count_monthly', '>=', $freePlanEvents)
            ->whereDoesntHave('owner.ownedTeams.lifecycleMails', fn (Builder $query): Builder => $query->where('mail', static::key()))));
    }

    public function isPersonal(): bool
    {
        return true;
    }

    /**
     * Repeats the once-per-owner check of the audience: two teams of one owner can
     * be due in the same run. Only other teams count, Laravel calls this again while
     * sending, when this team's row is already claimed.
     */
    public function shouldSend(): bool
    {
        return filled(config('mail.win_back_discount.code'))
            && ! LifecycleMail::withoutGlobalScope('team')->where('mail', static::key())->whereHas('team', fn (Builder $query): Builder => $query->whereBelongsTo($this->user, 'owner')->whereKeyNot($this->team->getKey()))->exists()
            && resolve(SubscriptionService::class)->hasReachedMonthlyEventLimit($this->team);
    }

    protected function compose(MailMessage $mail): MailMessage
    {
        $appName = config('app.name');
        ['code' => $code, 'percent' => $percent, 'months' => $months] = config('mail.win_back_discount');

        return $mail
            ->subject("Your app outgrew the {$appName} free plan")
            ->line("**{$this->team->name}** reached the free plan's monthly event limit, so new events are not recorded until next month.")
            ->line("Good problem to have! To keep the numbers complete, here is a small offer: use the code **{$code}** at checkout and get **{$percent}% off your first {$months} months** on any monthly plan.")
            ->line('Besides more events, a paid plan adds more projects, the data import, multi-currency revenue and the AI assistant.')
            ->action('See the plans', route('spark.portal'))
            ->line('Questions about which plan fits? Just reply, I read every mail myself.');
    }
}
