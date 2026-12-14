<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

test('the set password form is only for accounts without a password', function (): void {
    $user = User::factory()->withPersonalTeam()->create();
    $passwordHash = $user->password;

    $this->actingAs($user)
        ->post('/user/set-password', [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertForbidden();

    expect($user->fresh()->password)->toBe($passwordHash);
});

test('an account without a password can set one', function (): void {
    $user = User::factory()->withPersonalTeam()->create(['password' => null]);

    $this->actingAs($user)
        ->post('/user/set-password', [
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(Hash::check('new-password-123', $user->fresh()->password))->toBeTrue();
});
