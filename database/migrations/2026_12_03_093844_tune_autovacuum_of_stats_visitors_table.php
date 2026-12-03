<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The dashboard counts visitors with index-only scans, and those only skip the heap for
     * pages the visibility map marks as all-visible. The default insert trigger (20% of the
     * table) leaves months of new rows unmarked on a table of this size, which made the
     * period query 3 to 4 times slower. A fixed threshold keeps that tail small.
     */
    public function up(): void
    {
        DB::statement('ALTER TABLE stats_visitors SET (autovacuum_vacuum_insert_scale_factor = 0, autovacuum_vacuum_insert_threshold = 10000)');
    }
};
