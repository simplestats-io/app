<?php

namespace App\Notifications\Lifecycle;

use App\Enums\LifecycleMailGoal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;

class WinBackNotification extends LifecycleNotification
{
    public static function key(): string
    {
        return 'win_back';
    }

    public static function goal(): LifecycleMailGoal
    {
        return LifecycleMailGoal::SUBSCRIPTION;
    }

    /**
     * Only owners who left for real: no login and no data. Owners whose app still
     * sends data get the upgrade offer once they outgrow the free plan instead.
     * Ends before app:check-inactive-users starts its deletion warnings at 50 days.
     */
    public static function audience(): Builder
    {
        return static::withoutGrantedPlans(static::withoutDataSince(static::ownersInactiveBetween(30, 44), 14));
    }

    public function isPersonal(): bool
    {
        return true;
    }

    public function shouldSend(): bool
    {
        return filled(config('mail.win_back_discount.code'));
    }

    protected function compose(MailMessage $mail): MailMessage
    {
        $appName = config('app.name');
        ['code' => $code, 'percent' => $percent, 'months' => $months] = config('mail.win_back_discount');

        return $mail
            ->subject("{$percent}% off {$appName} if you give it another try")
            ->line("it's been a month since you last used {$appName}. I'd love to have you back, so here is a small nudge:")
            ->line("Use the code **{$code}** at checkout and get **{$percent}% off your first {$months} months** on any monthly plan.")
            ->action('Pick a plan', route('spark.portal'))
            ->line("And if {$appName} just wasn't the right fit, a quick reply with the reason helps me a lot.");
    }
}
