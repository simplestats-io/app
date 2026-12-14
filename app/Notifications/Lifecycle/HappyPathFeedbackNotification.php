<?php

namespace App\Notifications\Lifecycle;

use App\Models\Team;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Asks owners who actually use the product what convinced them and what is missing.
 * Positive replies are the candidates for reviews and case studies, which the founder
 * asks for by hand. No upper age limit: existing happy customers are asked once too.
 */
class HappyPathFeedbackNotification extends LifecycleNotification
{
    public static function key(): string
    {
        return 'happy_path_feedback';
    }

    public static function audience(): Builder
    {
        return static::withoutInvitedOwners(Team::query()
            ->where('personal_team', true)
            ->where('teams.created_at', '<=', now()->subDays(14))
            ->whereHas('owner', fn (Builder $query): Builder => $query->where('last_login_at', '>=', now()->subDays(7)))
            ->whereHas('owner.ownedTeams', fn (Builder $query): Builder => $query->whereExists(static::visitsSince(3))));
    }

    public function isPersonal(): bool
    {
        return true;
    }

    protected function compose(MailMessage $mail): MailMessage
    {
        $appName = config('app.name');

        return $mail
            ->subject("What do you like about {$appName}?")
            ->line("you've been using {$appName} for a while now and your data keeps coming in. Glad to see it!")
            ->line('Two quick questions, one line each is plenty:')
            ->line('**What convinced you to stay?** And **what is still missing?**')
            ->line('Just hit reply, I read every answer myself and it shapes what I build next.')
            ->line('P.S. If you know someone who would like it too, [share your invite link]('.$this->trackedUrl(route('recommendations.index')).'). You get a free month for every team that starts paying.');
    }
}
