<?php

use App\Models\Project;
use App\Models\User;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    $this->user = User::factory()->withPersonalTeam()->create();
    actingAs($this->user);

    $this->project = Project::factory()->for($this->user->currentTeam)->create();
    $this->project->tokens()->delete();
    $this->oldToken = $this->project->createTokenPlain(Project::TOKEN_NAME)->accessToken;
});

test('the project token is regenerated only via post', function (): void {
    $this->get(route('projects.token-regenerate', $this->project))
        ->assertMethodNotAllowed();

    expect($this->project->tokens()->pluck('id')->all())->toBe([$this->oldToken->id]);
});

test('the project token is regenerated with the correct password', function (): void {
    $this->post(route('projects.token-regenerate', $this->project), ['password' => 'password'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $tokens = $this->project->tokens()->get();

    expect($tokens)->toHaveCount(1)
        ->and($tokens->first()->id)->not->toBe($this->oldToken->id);
});

test('the project token is not regenerated with a wrong password', function (): void {
    $this->post(route('projects.token-regenerate', $this->project), ['password' => 'wrong-password'])
        ->assertSessionHasErrors('password');

    expect($this->project->tokens()->pluck('id')->all())->toBe([$this->oldToken->id]);
});
