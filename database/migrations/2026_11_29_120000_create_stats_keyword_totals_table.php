<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Search Console totals per keyword and day, queried without the page dimension.
     * Summing the per-page rows of stats_keyword_daily overcounts: Google counts one
     * impression per shown page, so a brand search with several of the site's pages
     * in the results would count several impressions and a worse average position.
     */
    public function up(): void
    {
        Schema::create('stats_keyword_totals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('team_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignId('stats_track_keyword_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->decimal('position', 7, 2)->default(0);

            $table->unique(['project_id', 'date', 'stats_track_keyword_id'], 'stats_keyword_totals_unique');
            $table->index(['team_id', 'date']);
        });
    }
};
