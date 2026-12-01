<?php

namespace App\Models;

use App\Concerns\HasPublicUuid;
use App\Enums\UserNotificationFrequency;
use App\Enums\UserNotificationType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;

class UserNotification extends Model
{
    use HasPublicUuid;

    protected $guarded = false;

    protected $hidden = [
        'id',
        'user_id',
        'notifiable_id',
        'notifiable_type',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function notifiable(): MorphTo
    {
        return $this->morphTo();
    }

    public function reportSentInPeriodOf(CarbonInterface $time): bool
    {
        return (bool) match ($this->frequency) {
            UserNotificationFrequency::DAILY => $this->sent_at?->isSameDay($time),
            UserNotificationFrequency::WEEKLY => $this->sent_at?->isSameWeek($time),
            UserNotificationFrequency::MONTHLY => $this->sent_at?->format('Y-m') === $time->format('Y-m'),
            default => false,
        };
    }

    public function updateSettings($key, $value): void
    {
        $settings = $this->settings;
        Arr::set($settings, $key, $value);
        $this->update(['settings' => $settings]);
    }

    protected function casts(): array
    {
        return [
            'frequency' => UserNotificationFrequency::class,
            'type' => UserNotificationType::class,
            'settings' => 'array',
            'sent_at' => 'datetime',
        ];
    }
}
