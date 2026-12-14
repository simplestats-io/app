<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('teams', function (Blueprint $table): void {
            $table->string('recommendation_code', 16)->nullable()->unique();
            $table->foreignId('recommended_by_team_id')->nullable()->index()->constrained('teams')->nullOnDelete();
            $table->timestamp('recommendation_rewarded_at')->nullable();
        });
    }
};
