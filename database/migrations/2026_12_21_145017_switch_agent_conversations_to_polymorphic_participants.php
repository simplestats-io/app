<?php

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Ai\Migrations\AiMigration;

return new class extends AiMigration
{
    public function up(): void
    {
        $conversationsTable = config('ai.conversations.tables.conversations', 'agent_conversations');
        $messagesTable = config('ai.conversations.tables.messages', 'agent_conversation_messages');

        Schema::table($conversationsTable, function (Blueprint $table): void {
            $table->dropIndex(['user_id', 'updated_at']);
            $table->renameColumn('user_id', 'participant_id');
            $table->string('participant_type')->nullable();
        });

        Schema::table($messagesTable, function (Blueprint $table): void {
            $table->dropIndex('conversation_index');
            $table->dropIndex(['user_id']);
            $table->renameColumn('user_id', 'participant_id');
            $table->string('participant_type')->nullable();
            $table->text('approval_state')->nullable();
        });

        $participantType = (new User)->getMorphClass();

        // Query builder on purpose: an Eloquent update would bump updated_at, which orders the conversation list.
        DB::table($conversationsTable)->whereNotNull('participant_id')->update(['participant_type' => $participantType]);
        DB::table($messagesTable)->whereNotNull('participant_id')->update(['participant_type' => $participantType]);

        Schema::table($conversationsTable, function (Blueprint $table): void {
            $table->index(['participant_type', 'participant_id', 'updated_at'], 'participant_updated_at_index');
        });

        Schema::table($messagesTable, function (Blueprint $table): void {
            $table->index(['conversation_id', 'participant_type', 'participant_id', 'updated_at'], 'conversation_index');
            $table->index(['participant_type', 'participant_id'], 'participant_index');
        });
    }
};
