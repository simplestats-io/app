<?php

namespace App\Services;

use App\Enums\RecommendationHintType;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecommendationService
{
    /**
     * Kept in the session like the visitor's UTMs (tracking_storage), so the program
     * sets no cookie of its own. It survives the OAuth redirect of a social sign-up.
     */
    public const string SESSION_KEY = 'recommendation_code';

    private const int INVITE_HINT_AFTER_DAYS = 14;

    public const string GITHUB_URL = 'https://github.com/simplestats-io/app';

    public static function isEnabled(): bool
    {
        return config('app.app_type') === 'saas';
    }

    /**
     * Billing is per user, so the link belongs to the personal team and is the same
     * whichever team the user has selected.
     */
    public function personalTeam(User $user): ?Team
    {
        return self::isEnabled() ? $user->personalTeam() : null;
    }

    public function welcomeDiscountCode(User $user): ?string
    {
        return $this->discountCodeFor($this->personalTeam($user));
    }

    /**
     * A churned owner back on the free plan already used their first month.
     */
    public function discountCodeFor(?Team $team): ?string
    {
        $code = config('app.recommendation.discount_code');

        return $team?->recommended_by_team_id !== null
            && filled($code)
            && $team->billingOwner?->sparkPlan()->name === SubscriptionService::PLAN_FREE
            && ! self::withPayingOwner(Team::query()->whereKey($team))->exists()
            ? $code
            : null;
    }

    /**
     * Members of an agency's team must not be pitched an own account, so the dashboard
     * hint only goes to the owner of the selected team.
     */
    public function ownedCurrentTeam(User $user): ?Team
    {
        $team = $user->currentTeam;

        return self::isEnabled() && $team instanceof Team && $user->ownsTeam($team) ? $team : null;
    }

    /**
     * Created on first use, so teams that never open the page need no code.
     */
    public function codeFor(Team $team): string
    {
        if ($team->recommendation_code === null) {
            do {
                $code = Str::lower(Str::random(8));
            } while (Team::query()->where('recommendation_code', $code)->exists());

            // Two requests at once must not hand out two different links.
            Team::query()->whereKey($team)->whereNull('recommendation_code')->update(['recommendation_code' => $code]);
            $team->recommendation_code = Team::query()->whereKey($team)->value('recommendation_code');
        }

        return $team->recommendation_code;
    }

    public function linkFor(Team $team): string
    {
        return route('recommendations.show', $this->codeFor($team));
    }

    public function findRecommender(string $code): ?Team
    {
        return Team::query()->where('recommendation_code', $code)->first();
    }

    public function remember(string $code): void
    {
        session()->put(self::SESSION_KEY, $code);
    }

    /**
     * Called for the personal team of a new user. The code is pulled from the session, so
     * a second account in the same session is not attributed again. Self-recommendations with
     * a second account are caught in the manual review on the Filament page.
     */
    public function attribute(Team $team): void
    {
        $code = session()->pull(self::SESSION_KEY);

        if (! self::isEnabled() || ! is_string($code)) {
            return;
        }

        $recommender = $this->findRecommender($code);

        if ($recommender !== null) {
            $team->recommendedBy()->associate($recommender)->save();
        }
    }

    /**
     * @return array{signed_up: int, paying: int, rewarded: int}
     */
    public function stats(Team $team): array
    {
        return [
            'signed_up' => $team->recommendations()->count(),
            'paying' => self::withPayingOwner($team->recommendations()->getQuery())->count(),
            'rewarded' => $team->recommendations()->whereNotNull('recommendation_rewarded_at')->count(),
        ];
    }

    /**
     * The welcome hint brings the recommended owner the discount code, the invite hint
     * asks owners who have used the app for a while to share their link.
     *
     * @return array{type: string, code?: string, githubUrl?: string, shareUrl?: string}|null
     */
    public function dashboardHint(User $user): ?array
    {
        if (! self::isEnabled()) {
            return $this->selfHostedShareHint($user);
        }

        $team = $this->ownedCurrentTeam($user);

        if (! $team instanceof Team) {
            return null;
        }

        $settings = $user->settings ?? [];

        if (! ($settings[RecommendationHintType::WELCOME->hiddenSetting()] ?? false)
            && ($discountCode = $this->discountCodeFor($team)) !== null) {
            return ['type' => RecommendationHintType::WELCOME->value, 'code' => $discountCode];
        }

        if (! ($settings[RecommendationHintType::INVITE->hiddenSetting()] ?? false)
            && $team->created_at <= now()->subDays(self::INVITE_HINT_AFTER_DAYS)
            && $team->hasReceivedData()) {
            return ['type' => RecommendationHintType::INVITE->value];
        }

        return null;
    }

    /**
     * Self-hosted has no invite program, so the admin running the installation is asked
     * to share the project instead. Owners of further teams are often the admin's clients.
     *
     * @return array{type: string, githubUrl: string, shareUrl: string}|null
     */
    private function selfHostedShareHint(User $user): ?array
    {
        $team = $user->currentTeam;

        if (! $user->isAdmin()
            || ! $team instanceof Team
            || ! $team->personal_team
            || ! $user->ownsTeam($team)
            || ($user->settings[RecommendationHintType::SHARE->hiddenSetting()] ?? false)
            || $team->created_at > now()->subDays(self::INVITE_HINT_AFTER_DAYS)
            || ! $team->hasReceivedData()) {
            return null;
        }

        return [
            'type' => RecommendationHintType::SHARE->value,
            'githubUrl' => self::GITHUB_URL,
            'shareUrl' => self::shareOnXUrl(),
        ];
    }

    public static function shareOnXUrl(): string
    {
        return 'https://x.com/intent/post?'.Arr::query([
            'text' => 'I self-host @SimpleStats_io to see where my users come from and what they end up paying. Server-side, open source, made for Laravel.',
            'url' => 'https://simplestats.io',
        ]);
    }

    /**
     * Only a completed transaction with an amount counts: the recommendation discount makes
     * the first transaction of a recommended team free.
     *
     * @param  Builder<Team>  $query
     * @return Builder<Team>
     */
    public static function withPayingOwner(Builder $query): Builder
    {
        return $query->whereHas('billingOwner', fn (Builder $query): Builder => $query
            ->whereExists(self::paidTransactions('users.id')));
    }

    /**
     * Query builder: Cashier's Transaction model is missing on self-hosted builds.
     */
    public static function paidTransactions(string $billableIdColumn): QueryBuilder
    {
        return DB::table('transactions')
            ->whereColumn('transactions.billable_id', $billableIdColumn)
            ->where('transactions.billable_type', (new User)->getMorphClass())
            ->where('transactions.status', 'completed')
            ->whereRaw('CAST(transactions.total AS numeric) > 0');
    }
}
