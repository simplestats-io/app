<?php

namespace App\Jobs;

use App\Concerns\RetriesDelivery;
use App\Helpers\AppHelper;
use App\Models\LifecycleMail;
use App\Models\User;
use App\Notifications\Lifecycle\LifecycleNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Sends a lifecycle mail whose `lifecycle_mails` row is already claimed, so the scheduler never
 * queues it twice. Only the retries of this job can repeat it, when the mail left before an error.
 *
 * Holds ids instead of models: LifecycleMail is team-scoped, and restoring it in the worker would
 * run its team scope with a missing or stale context.
 */
class SendLifecycleMail implements ShouldQueue
{
    use Queueable;
    use RetriesDelivery;

    /**
     * @param  class-string<LifecycleNotification>  $mail
     */
    public function __construct(public string $mail, public int $lifecycleMailId) {}

    /**
     * @return list<string>
     */
    public function tags(): array
    {
        return ['lifecycle-mail', $this->mail::key()];
    }

    public function handle(): void
    {
        $record = LifecycleMail::withoutGlobalScope('team')->with('team.owner')->find($this->lifecycleMailId);
        $owner = $record?->team?->owner;

        if (! $owner instanceof User || $owner->trashed() || $owner->lifecycle_mails_opted_out_at !== null) {
            return;
        }

        AppHelper::actingForTeam($record->team_id, null, fn () => $owner->notify(new $this->mail($owner, $record->team, $record)));
    }
}
