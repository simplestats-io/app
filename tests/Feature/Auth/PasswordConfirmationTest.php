<?php

use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Jetstream\Features;

test('confirm password screen can be rendered', function (): void {
    $user = Features::hasTeamFeatures()
                    ? User::factory()->withPersonalTeam()->create()
                    : User::factory()->withPersonalTeam()->create();

    $response = $this->actingAs($user)->get('/user/confirm-password');

    $response->assertStatus(200);
});

test('password can be confirmed', function (): void {
    $user = User::factory()->withPersonalTeam()->create();

    $response = $this->actingAs($user)->post('/user/confirm-password', [
        'password' => 'password',
    ]);

    $response->assertRedirect();
    $response->assertSessionHasNoErrors();
});

test('password is not confirmed with invalid password', function (): void {
    $user = User::factory()->withPersonalTeam()->create();

    $response = $this->actingAs($user)->post('/user/confirm-password', [
        'password' => 'wrong-password',
    ]);

    $response->assertSessionHasErrors();
});

test('password confirmation is throttled independently of other throttled routes', function (): void {
    $user = User::factory()->withPersonalTeam()->create();

    foreach (range(1, 6) as $attempt) {
        $this->actingAs($user)->deleteJson(route('ai.pending-actions.destroy', (string) Str::uuid()))->assertHeader('X-RateLimit-Limit', 30);
    }

    foreach (range(1, 6) as $attempt) {
        $this->actingAs($user)->postJson('/user/confirm-password', ['password' => 'wrong-password'])->assertUnprocessable();
    }

    $this->actingAs($user)->postJson('/user/confirm-password', ['password' => 'password'])->assertTooManyRequests();
});
