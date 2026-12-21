<?php

use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Jetstream\Contracts\DeletesUsers;

function createConversationFor(User $user): Conversation
{
    $conversation = $user->conversations()->create(['id' => (string) Str::uuid7(), 'title' => 'How many visitors?']);

    foreach (['user', 'assistant'] as $role) {
        $conversation->messages()->create([
            'id' => (string) Str::uuid7(),
            'participant_type' => $user->getMorphClass(),
            'participant_id' => $user->id,
            'agent' => 'agent',
            'role' => $role,
            'content' => 'content',
            'attachments' => [],
            'tool_calls' => [],
            'tool_results' => [],
            'usage' => [],
            'meta' => [],
        ]);
    }

    return $conversation;
}

it('deletes the conversations of a permanently deleted user and keeps those of others', function (): void {
    $user = User::factory()->withPersonalTeam()->create();
    $otherUser = User::factory()->withPersonalTeam()->create();
    createConversationFor($user);
    createConversationFor($user);
    $otherConversation = createConversationFor($otherUser);

    resolve(DeletesUsers::class)->delete($user);

    expect(Conversation::pluck('id')->all())->toBe([$otherConversation->id])
        ->and(ConversationMessage::pluck('conversation_id')->all())->toBe([$otherConversation->id, $otherConversation->id]);
});

it('deletes the conversations when the grace window ends', function (): void {
    $user = User::factory()->withPersonalTeam()->create(['deleted_at' => now()->subMonths(3)]);
    createConversationFor($user);

    $this->artisan('app:purge-pending-deleted-users')->assertSuccessful();

    expect(Conversation::count())->toBe(0)
        ->and(ConversationMessage::count())->toBe(0);
});

it('keeps the conversations of a soft-deleted user', function (): void {
    $user = User::factory()->withPersonalTeam()->create();
    $conversation = createConversationFor($user);

    $user->delete();
    $this->artisan('app:purge-pending-deleted-users')->assertSuccessful();

    expect($user->fresh()->trashed())->toBeTrue()
        ->and($user->conversations()->sole()->id)->toBe($conversation->id)
        ->and($conversation->messages()->count())->toBe(2);
});

it('deletes messages whose conversation no longer exists', function (): void {
    $user = User::factory()->withPersonalTeam()->create();
    createConversationFor($user)->delete();

    resolve(DeletesUsers::class)->delete($user);

    expect(ConversationMessage::count())->toBe(0);
});

it('cleans up conversations left behind by users deleted earlier', function (): void {
    $purgedUser = User::factory()->create();
    $trashedUser = User::factory()->create(['deleted_at' => now()]);
    $activeUser = User::factory()->create();
    createConversationFor($purgedUser);
    $keptIds = [createConversationFor($trashedUser)->id, createConversationFor($activeUser)->id];
    $keptIds[] = Conversation::create(['id' => (string) Str::uuid7(), 'title' => 'No participant'])->id;
    $purgedUser->forceDelete();

    (require database_path('migrations/2026_12_21_151445_delete_orphaned_agent_conversations.php'))->up();

    expect(Conversation::pluck('id')->all())->toEqualCanonicalizing($keptIds)
        ->and(ConversationMessage::distinct()->pluck('conversation_id')->all())->toEqualCanonicalizing(array_slice($keptIds, 0, 2));
});
