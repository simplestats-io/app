<?php

namespace App\Notifications\Lifecycle;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;

class InactiveHelpNotification extends LifecycleNotification
{
    public static function key(): string
    {
        return 'inactive_help';
    }

    public static function audience(): Builder
    {
        return static::ownersInactiveBetween(14, 29);
    }

    public function isPersonal(): bool
    {
        return true;
    }

    protected function compose(MailMessage $mail): MailMessage
    {
        $appName = config('app.name');
        $calendarUrl = $this->trackedUrl(config('mail.founder.calendar_url'));

        return $mail
            ->subject("Can I help you with {$appName}?")
            ->line("I noticed you haven't been in {$appName} for two weeks. Maybe it simply does what you need, maybe something didn't click.")
            ->line("If you'd like a second pair of eyes on your setup or your numbers, [pick a slot in my calendar]({$calendarUrl}). 30 minutes, no sales pitch, I just want {$appName} to be useful for you.")
            ->line("Not your thing? Just reply and tell me what's missing, I read every mail myself.");
    }
}
