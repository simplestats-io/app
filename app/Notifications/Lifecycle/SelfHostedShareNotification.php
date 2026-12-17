<?php

namespace App\Notifications\Lifecycle;

use App\Models\Team;
use App\Services\RecommendationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\HtmlString;

/**
 * Self-hosters never meet us, so this is the one moment we ask them to spread the word:
 * once, after two weeks of real data. Only the admin who runs the installation gets it,
 * the owners of further teams are often the operator's clients.
 */
class SelfHostedShareNotification extends LifecycleNotification
{
    public static function key(): string
    {
        return 'self_hosted_share';
    }

    public static function forSelfHosted(): bool
    {
        return true;
    }

    public static function audience(): Builder
    {
        return Team::query()
            ->where('personal_team', true)
            ->where('teams.created_at', '<=', now()->subDays(14))
            ->whereHas('owner', fn (Builder $query): Builder => $query->where('is_admin', true))
            ->whereExists(static::visitsSince(7));
    }

    public function isPersonal(): bool
    {
        return true;
    }

    protected function compose(MailMessage $mail): MailMessage
    {
        $appName = config('app.name');

        return $mail
            ->subject("Enjoying {$appName}? Spread the love")
            ->line("you've been running {$appName} for two weeks now and your data keeps coming in. Glad it works for you!")
            ->line("{$appName} is a small open source project, so word of mouth is what helps it most. If you like it, two small things go a long way:")
            ->line('**A star on GitHub** helps other developers find the project and shows them it is actively used.')
            // Lines added before the action render above the button, lines after it below.
            ->action('Star on GitHub', RecommendationService::GITHUB_URL)
            ->line("**A short post on X** reaches people who are still looking for analytics made for Laravel. I've prepared one for you, feel free to change it.")
            // MailMessage holds a single action, so the second button renders the same mail component by hand.
            ->line(new HtmlString(view('vendor.mail.html.button', [
                'url' => $this->trackedUrl(RecommendationService::shareOnXUrl()),
                'slot' => 'Share on X',
            ])->render()))
            ->line('And if something bugs you or is missing, just hit reply. I read every answer myself.');
    }
}
