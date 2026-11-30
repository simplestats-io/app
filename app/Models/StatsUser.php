<?php

namespace App\Models;

use App\Concerns\HasCustomProperties;
use App\Concerns\HasStatsRelations;
use App\Concerns\HasStatsTracking;
use App\Contracts\Propertyable;
use App\Notifications\ProjectAlertRegistrationNotification;
use App\Observers\StatsObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(StatsObserver::class)]
class StatsUser extends BaseStat implements Propertyable
{
    use HasCustomProperties;
    use HasStatsRelations;
    use HasStatsTracking;

    public $incrementing = false;

    /**
     * @return HasMany<StatsLogin, $this>
     */
    public function statsLogins(): HasMany
    {
        return $this->hasMany(StatsLogin::class);
    }

    /**
     * @return HasMany<StatsPayment, $this>
     */
    public function statsPayments(): HasMany
    {
        return $this->hasMany(StatsPayment::class);
    }

    public function sendRegistrationAlerts(): void
    {
        // Before the recipient check: a first registration without alert recipients is still the first.
        $isFirstRegistration = $this->claimFirstOfProject();

        $notifications = $this->project->userAlertNotifications()->with('user')
            ->where('settings->tracking->registrations', true)
            ->get();

        foreach ($notifications as $notification) {
            $notification->user->notify(new ProjectAlertRegistrationNotification($this, $notification, $isFirstRegistration));
        }
    }

    /**
     * Imported data never goes through the ingest, it only rules a project out. Imported
     * payments count too: their users are placeholders without data_import_id.
     */
    public function claimFirstOfProject(): bool
    {
        return $this->project->claimFirstTracked('first_registration_tracked_at')
            && static::withoutGlobalScopes()->whereBelongsTo($this->project)->whereNotNull('data_import_id')->doesntExist()
            && StatsPayment::withoutGlobalScopes()->whereBelongsTo($this->project)->whereNotNull('data_import_id')->doesntExist();
    }
}
