<?php

namespace App\Concerns;

/**
 * Retry settings for the jobs of the ingest queue. The backoff rides out a short database outage:
 * retried at once, every attempt runs within the same second, and a job that fails for good cannot
 * even be stored, because failed_jobs lives in that database.
 */
trait RetriesIngest
{
    public int $tries = 4;

    /** @var list<int> */
    public array $backoff = [5, 30, 120];
}
