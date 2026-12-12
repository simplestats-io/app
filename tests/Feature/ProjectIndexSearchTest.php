<?php

use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;

beforeEach(function (): void {
    // Created before logging in: the team scope would otherwise force the own team onto it.
    Project::factory()->create([
        'name' => 'Acme Foreign',
        'domain' => 'acme-foreign.test',
        'team_id' => User::factory()->withPersonalTeam()->create()->currentTeam->id,
    ]);

    $this->user = User::factory()->withPersonalTeam()->create();
    $team = $this->user->currentTeam;
    actingAs($this->user);

    Project::factory()->for($team)->create(['name' => 'Acme Shop', 'domain' => 'shop.test']);
    Project::factory()->for($team)->create(['name' => 'Blog', 'domain' => 'blog.acme.test']);
    Project::factory()->for($team)->create(['name' => 'Landing 100%', 'domain' => 'landing.test']);
});

test('the project list is unfiltered without a search term', function (): void {
    $this->get(route('projects.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('search', '')
            ->has('projects.data', 3));
});

test('the search matches name and domain case-insensitively within the own team', function (): void {
    $this->get(route('projects.index', ['search' => 'ACME']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('search', 'ACME')
            ->where('projects.total', 2)
            ->where('projects.data', fn (Collection $projects): bool => $projects->pluck('name')->sort()->values()->all() === ['Acme Shop', 'Blog']));
});

test('like wildcards in the search term are matched literally', function (string $term, int $expected): void {
    $this->get(route('projects.index', ['search' => $term]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('projects.total', $expected));
})->with([
    'percent sign' => ['%', 1],
    'underscore' => ['_', 0],
]);

test('the pagination links keep the search term', function (): void {
    Project::factory()->for($this->user->currentTeam)->count(11)->sequence(fn ($sequence): array => ['name' => "Paged {$sequence->index}"])->create();

    $this->get(route('projects.index', ['search' => 'Paged']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
            ->where('projects.total', 11)
            ->has('projects.data', 10)
            ->where('projects.next_page_url', fn (string $url): bool => Str::containsAll($url, ['search=Paged', 'page=2'])));
});

test('a search term that is not a string is rejected', function (): void {
    $this->get(route('projects.index', ['search' => ['acme']]))
        ->assertSessionHasErrors('search');
});
