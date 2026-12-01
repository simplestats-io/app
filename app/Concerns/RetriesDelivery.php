<?php

namespace App\Concerns;

/**
 * Retry settings for queued mails and notifications, read by Laravel's SendQueuedMailable and
 * SendQueuedNotifications. The backoff rides out a short SMTP outage instead of failing at once.
 */
trait RetriesDelivery
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];
}
