<?php

namespace App\Notifications\Lifecycle;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;

class InactiveCaseStudyNotification extends LifecycleNotification
{
    public static function key(): string
    {
        return 'inactive_case_study';
    }

    /**
     * Only for owners who saw their own data once, the others get the setup and feedback mails.
     */
    public static function audience(): Builder
    {
        return static::ownersInactiveBetween(7, 13)
            ->whereHas('owner.ownedTeams', fn (Builder $query): Builder => $query->where('events_count_overall', '>', 0));
    }

    protected function compose(MailMessage $mail): MailMessage
    {
        $appName = config('app.name');

        return $mail
            ->subject("How other Laravel teams use {$appName}")
            ->line("it's been a week since you last looked at your {$appName} dashboard, so here is what others get out of it:")
            ->line('**Finotive Group** tracks registrations and payments on the server, so ad blockers no longer hide part of their conversions: "We now have a crystal-clear view of our payment and registration conversions."')
            ->line('**Trollgames** links every payment back to the campaign that brought the user: "We can quickly see which of our campaigns are truly profitable."')
            ->line('**Mastering Laravel** replaced Fathom and moved all historical data over with the importer.')
            ->line('All of it runs on our Laravel client package, set up in a few minutes.')
            ->action('Open your dashboard', route('dashboard'));
    }
}
