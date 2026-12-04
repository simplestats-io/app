<?php

namespace Database\Factories;

use App\Models\Project;
use App\Models\ShareLink;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ShareLink>
 */
class ShareLinkFactory extends Factory
{
    protected $model = ShareLink::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'project_id' => fn () => Project::factory(),
            'team_id' => fn (array $attributes) => Project::withoutGlobalScopes()->findOrFail($attributes['project_id'])->team_id,
            'show_revenue' => false,
            'show_breakdowns' => true,
            'expires_at' => null,
        ];
    }

    public function expired(): static
    {
        return $this->state(['expires_at' => now()->utc()->subDay()->format('Y-m-d H:i:s')]);
    }
}
