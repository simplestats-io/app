<?php

namespace App\Models;

use App\Concerns\HasCounterByStatsUser;
use App\Concerns\HasStatsUserAssurance;
use App\Enums\SubscriptionInterval;
use App\Notifications\ProjectAlertPaymentNotification;
use App\Observers\StatsObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[ObservedBy(StatsObserver::class)]
class StatsPayment extends BaseStat
{
    use HasCounterByStatsUser;
    use HasStatsUserAssurance;

    public $incrementing = false;

    /**
     * @return BelongsTo<StatsUser, $this>
     */
    public function statsUser(): BelongsTo
    {
        return $this->belongsTo(StatsUser::class);
    }

    /**
     * @return BelongsTo<StatsVisitor, $this>
     */
    public function statsVisitor(): BelongsTo
    {
        return $this->belongsTo(StatsVisitor::class);
    }

    public function sendPaymentAlerts(): void
    {
        // Before the recipient check: a first payment without alert recipients is still the first.
        $isFirstPayment = $this->claimFirstOfProject();

        $notifications = $this->project->userAlertNotifications()->with('user')
            ->where('settings->tracking->payments', true)
            ->get();

        foreach ($notifications as $notification) {
            $notification->user->notify(new ProjectAlertPaymentNotification($this, $notification, $isFirstPayment));
        }
    }

    /**
     * Atomic on the project row, so two payment jobs running in parallel cannot both
     * (or neither) be first, and a refunded and deleted first payment does not make
     * the next one first again. Imported payments never go through the ingest, they
     * only rule a project out.
     */
    public function claimFirstOfProject(): bool
    {
        if ($this->project->first_payment_tracked_at !== null) {
            return false;
        }

        $claimed = Project::withoutGlobalScopes()
            ->whereKey($this->project_id)
            ->whereNull('first_payment_tracked_at')
            ->toBase()
            ->update(['first_payment_tracked_at' => now()->utc()->format('Y-m-d H:i:s')]) === 1;

        return $claimed && static::withoutGlobalScopes()
            ->whereBelongsTo($this->project)
            ->whereNotNull('data_import_id')
            ->doesntExist();
    }

    protected function casts(): array
    {
        return [
            'time' => 'datetime',
            'gross' => 'float',
            'net' => 'float',
            'orig_gross' => 'float',
            'orig_net' => 'float',
            'subscription_interval' => SubscriptionInterval::class,
        ];
    }
}
