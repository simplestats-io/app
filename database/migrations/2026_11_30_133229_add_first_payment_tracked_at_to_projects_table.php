<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('projects', function (Blueprint $table): void {
            $table->timestamp('first_payment_tracked_at')->nullable();
        });

        // Raw on purpose: a bulk backfill, no model events wanted. Projects with payments
        // must not get a "first payment" alert for their next one.
        DB::table('projects')
            ->whereExists(fn ($query) => $query->from('stats_payments')->whereColumn('stats_payments.project_id', 'projects.id'))
            ->update(['first_payment_tracked_at' => DB::raw('(SELECT MIN(time_utc) FROM stats_payments WHERE stats_payments.project_id = projects.id)')]);
    }
};
