<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // CREATE INDEX CONCURRENTLY and VACUUM cannot run inside a transaction
    public $withinTransaction = false;

    /**
     * Lets the grouped dashboard cards read a visitor's dimensions from the index instead of
     * the heap; `id` is included for the page views join. With a stale visibility map the
     * index is slower than none, hence the vacuum right after the build. A cancelled
     * concurrent build leaves an invalid index behind that IF NOT EXISTS would keep.
     */
    public function up(): void
    {
        $index = 'stats_visitors_team_id_project_id_time_dimensions_index';

        if (DB::scalar('SELECT NOT indisvalid FROM pg_index WHERE indexrelid = to_regclass(?)', [$index])) {
            DB::statement("DROP INDEX CONCURRENTLY $index");
        }

        DB::statement(<<<SQL
            CREATE INDEX CONCURRENTLY IF NOT EXISTS $index
            ON stats_visitors (team_id, project_id, "time")
            INCLUDE (
                id,
                stats_track_source_id, stats_track_medium_id, stats_track_campaign_id,
                stats_track_term_id, stats_track_content_id, stats_track_referer_id,
                stats_page_entry_id,
                stats_location_country_id, stats_location_region_id, stats_location_city_id,
                stats_device_type_id, stats_device_platform_id, stats_device_browser_id
            )
            SQL);

        DB::statement('VACUUM stats_visitors');
    }
};
