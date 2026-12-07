<?php

use App\Filament\Resources\Users\Actions\DeletePermanentlyAction;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Jobs\DeleteUserPermanently;
use App\Models\Project;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->skipUnlessSaas();

    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->actingAs($this->admin);

    $this->user = User::factory()->withPersonalTeam()->create();
});

it('deletes a user with their teams and projects after confirming email and password', function (): void {
    $team = $this->user->ownedTeams()->first();
    $project = Project::factory()->for($team)->create();

    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->callAction(TestAction::make('deletePermanently'), [
            'user' => $this->user->uuid,
            'password' => 'password',
        ])
        ->callMountedAction();

    expect(User::withTrashed()->find($this->user->id))->toBeNull()
        ->and($team->fresh())->toBeNull()
        ->and(Project::withoutGlobalScopes()->find($project->id))->toBeNull();
});

it('soft-deletes right away and queues the permanent deletion on the low queue', function (): void {
    Queue::fake();

    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->callAction(TestAction::make('deletePermanently'), [
            'user' => $this->user->uuid,
            'password' => 'password',
        ])
        ->callMountedAction();

    expect($this->user->fresh()->trashed())->toBeTrue();
    Queue::assertPushedOn('low', DeleteUserPermanently::class);
});

it('refuses the permanent deletion with another user or a wrong password', function (bool $otherUser, string $password, string $field): void {
    Queue::fake();

    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->callAction(TestAction::make('deletePermanently'), [
            'user' => $otherUser ? $this->admin->uuid : $this->user->uuid,
            'password' => $password,
        ])
        ->assertHasFormErrors([$field])
        ->assertActionNotMounted(TestAction::make('confirmDeletePermanently'));

    expect($this->user->fresh()->trashed())->toBeFalse();
    Queue::assertNothingPushed();
})->with([
    'other user' => [true, 'password', 'user'],
    'wrong password' => [false, 'wrong-password', 'password'],
]);

it('asks a second time before deleting and keeps the user when that is cancelled', function (): void {
    Queue::fake();

    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->callAction(TestAction::make('deletePermanently'), [
            'user' => $this->user->uuid,
            'password' => 'password',
        ])
        ->assertActionMounted(TestAction::make('confirmDeletePermanently'));

    expect($this->user->fresh()->trashed())->toBeFalse();
    Queue::assertNothingPushed();
});

it('deactivates a user without deleting their data', function (): void {
    $team = $this->user->ownedTeams()->first();

    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->callAction(TestAction::make('delete'));

    expect($this->user->fresh()->trashed())->toBeTrue()
        ->and($team->fresh())->not->toBeNull();
});

it('offers no bulk delete', function (): void {
    Livewire::test(ListUsers::class)
        ->assertActionDoesNotExist(TestAction::make('delete')->bulk());
});

it('keeps a user that was restored while the deletion job waited', function (): void {
    $this->user->delete();
    $job = new DeleteUserPermanently($this->user);
    $this->user->restore();

    dispatch_sync($job);

    expect($this->user->fresh())->not->toBeNull();
});

it('offers no deactivation for users with a running subscription', function (): void {
    $this->user->subscriptions()->create(['type' => 'default', 'paddle_id' => 'sub_test', 'status' => 'active']);

    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->assertActionHidden('delete')
        ->assertActionVisible('deletePermanently');
});

it('warns when owned teams have other members', function (): void {
    $this->user->ownedTeams()->first()->users()->attach(User::factory()->create(), ['role' => 'editor']);

    expect(DeletePermanentlyAction::ownedTeamsWarning($this->user))->toContain('1 other member(s)')
        ->and(DeletePermanentlyAction::ownedTeamsWarning($this->admin))->toBe('');
});

it('offers the user actions on the edit page, but not on the own account', function (): void {
    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->assertActionVisible('impersonate')
        ->assertActionVisible('delete')
        ->assertActionVisible('deletePermanently');

    Livewire::test(EditUser::class, ['record' => $this->admin->uuid])
        ->assertActionHidden('impersonate')
        ->assertActionHidden('delete')
        ->assertActionHidden('deletePermanently');
});

it('returns to the user list after deleting from the edit page', function (): void {
    Queue::fake();

    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->callAction('deletePermanently', [
            'user' => $this->user->uuid,
            'password' => 'password',
        ])
        ->callMountedAction()
        ->assertRedirect(UserResource::getUrl('index'));

    expect($this->user->fresh()->trashed())->toBeTrue();
});

it('returns to the user list after deactivating from the edit page', function (): void {
    Livewire::test(EditUser::class, ['record' => $this->user->uuid])
        ->callAction('delete')
        ->assertRedirect(UserResource::getUrl('index'));

    expect($this->user->fresh()->trashed())->toBeTrue();
});
