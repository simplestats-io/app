<?php

use App\Enums\StatsRangeType;
use App\Models\StatsAggregation;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Hour ranges longer than a day used to merge the same hour of different days, and the
     * cache key does not contain the range length, so such buckets were also served to
     * 24 hour views. They refill lazily with the corrected numbers.
     *
     * Runs after the index build on purpose: the release that is still live during the
     * migrations refills these buckets with the old numbers, so the gap has to stay short.
     */
    public function up(): void
    {
        StatsAggregation::query()
            ->where('type', StatsRangeType::HOUR)
            ->where('kind', 'period')
            ->delete();
    }
};
