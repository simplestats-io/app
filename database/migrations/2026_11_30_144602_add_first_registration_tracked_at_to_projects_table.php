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
            $table->timestamp('first_registration_tracked_at')->nullable();
        });

        // Raw on purpose: a bulk backfill, no model events wanted. Projects with registrations
        // must not get a "first registration" alert for their next one. Placeholder shells
        // (registered = false) of logins and payments are no registration. Only NULL matters,
        // so no MIN(time_utc) scan over stats_users.
        DB::table('projects')
            ->whereExists(fn ($query) => $query->from('stats_users')->whereColumn('stats_users.project_id', 'projects.id')->where('stats_users.registered', true))
            ->update(['first_registration_tracked_at' => now()->utc()->format('Y-m-d H:i:s')]);
    }
};
