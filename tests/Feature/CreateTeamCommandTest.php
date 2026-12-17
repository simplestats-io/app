<?php

use App\Models\User;

beforeEach(function (): void {
    $this->owner = User::factory()->withPersonalTeam()->create(['email' => 'joel@example.com']);
});

it('creates an additional team owned by an existing user', function (): void {
    $this->artisan('app:create-team', ['name' => 'Mastering Laravel', 'owner' => 'joel@example.com'])->assertSuccessful();

    $team = $this->owner->ownedTeams()->where('name', 'Mastering Laravel')->sole();

    expect($team->personal_team)->toBeFalse()
        ->and($this->owner->fresh()->allTeams())->toHaveCount(2)
        ->and($this->owner->fresh()->currentTeam->is($this->owner->personalTeam()))->toBeTrue();
});

it('finds the owner regardless of how the email is capitalized', function (): void {
    $this->artisan('app:create-team', ['name' => 'Mastering Laravel', 'owner' => ' Joel@Example.com'])->assertSuccessful();

    expect($this->owner->ownedTeams()->count())->toBe(2);
});

it('fails for an unknown owner without creating a team', function (): void {
    $this->artisan('app:create-team', ['name' => 'Mastering Laravel', 'owner' => 'nobody@example.com'])
        ->expectsOutputToContain('app:create-new-user')
        ->assertFailed();

    expect($this->owner->ownedTeams()->count())->toBe(1);
});

it('rejects names longer than the team form allows', function (): void {
    $this->artisan('app:create-team', ['name' => str_repeat('a', 31), 'owner' => 'joel@example.com'])->assertFailed();

    expect($this->owner->ownedTeams()->count())->toBe(1);
});
