<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lifecycle_mails', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable()->after('id');
            $table->timestamp('clicked_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
        });

        // Raw on purpose: a bulk backfill, no model events wanted.
        DB::table('lifecycle_mails')->whereNull('uuid')->update(['uuid' => DB::raw('gen_random_uuid()')]);

        Schema::table('lifecycle_mails', function (Blueprint $table): void {
            $table->uuid('uuid')->nullable(false)->change();
            $table->unique('uuid');
        });
    }
};
