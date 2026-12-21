<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

return new class extends Migration
{
    /**
     * Until now permanently deleting a user left their conversations behind.
     */
    public function up(): void
    {
        foreach ([ConversationMessage::class, Conversation::class] as $model) {
            $model::query()
                ->where('participant_type', (new User)->getMorphClass())
                // withTrashed: soft-deleted users can still be restored with their conversations.
                ->whereNotIn('participant_id', User::withTrashed()->select('id'))
                ->delete();
        }
    }
};
