<?php

namespace App\Enums;

use App\Models\LifecycleMail;
use App\Models\StatsVisitor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LaracraftTech\LaravelUsefulAdditions\Traits\UsefulEnums;

/**
 * What a lifecycle mail tries to achieve. Each goal is measured from data the app
 * keeps anyway, so the conversion needs no tracking pixel.
 */
enum LifecycleMailGoal: string
{
    use UsefulEnums;

    case LOGIN = 'login';
    case DATA = 'data';
    case SUBSCRIPTION = 'subscription';

    /**
     * Data and subscriptions only count within this window. A login counts however
     * late it happened, users only store their latest one.
     */
    private const int DAYS_TO_CONVERT = 14;

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function toOptions(): array
    {
        return collect(self::cases())->map(fn (LifecycleMailGoal $goal): array => [
            'id' => $goal->value,
            'name' => $goal->title(),
        ])->all();
    }

    public function title(): string
    {
        return match ($this) {
            self::LOGIN => 'Logged in again',
            self::DATA => 'Data arrived',
            self::SUBSCRIPTION => 'Subscribed',
        };
    }

    /**
     * @param  Builder<LifecycleMail>  $mails
     * @return Builder<LifecycleMail>
     */
    public function reached(Builder $mails): Builder
    {
        return match ($this) {
            self::LOGIN => $mails->whereHas('team.owner', fn (Builder $query): Builder => $query
                ->whereColumn('users.last_login_at', '>', 'lifecycle_mails.sent_at')),
            // `time` is in the team timezone, a few hours off do not matter for this ratio.
            self::DATA => $mails->whereExists(StatsVisitor::withoutGlobalScopes()
                ->whereColumn('stats_visitors.team_id', 'lifecycle_mails.team_id')
                ->whereColumn('stats_visitors.time', '>=', 'lifecycle_mails.sent_at')
                ->whereRaw('stats_visitors.time < lifecycle_mails.sent_at + make_interval(days => ?)', [self::DAYS_TO_CONVERT])),
            // Query builder: Cashier's Subscription model is missing on self-hosted builds.
            self::SUBSCRIPTION => $mails->whereHas('team', fn (Builder $query): Builder => $query
                ->whereExists(fn (QueryBuilder $query): QueryBuilder => $query
                    ->from('subscriptions')
                    ->whereColumn('subscriptions.billable_id', 'teams.user_id')
                    ->where('subscriptions.billable_type', (new User)->getMorphClass())
                    ->whereColumn('subscriptions.created_at', '>=', 'lifecycle_mails.sent_at')
                    ->whereRaw('subscriptions.created_at < lifecycle_mails.sent_at + make_interval(days => ?)', [self::DAYS_TO_CONVERT]))),
        };
    }
}
