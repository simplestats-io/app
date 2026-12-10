<?php

namespace App\Jobs;

use App\Concerns\RetriesIngest;
use App\Models\Project;
use App\Models\StatsVisitor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Context;

abstract class BaseStatsTrack implements ShouldQueue
{
    use Queueable;
    use RetriesIngest;

    protected ?Project $project = null;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected array $input,
    ) {
        $this->onQueue('ingest');
    }

    public function tags(): array
    {
        $tags = [
            'StatsTrack',
        ];

        if ($projectId = Context::get('project_id')) {
            $tags[] = 'Project:'.$projectId;
        }

        if (isset($this->input['id'])) {
            $tags[] = 'ID:'.$this->input['id'];
        }

        if (isset($this->input['ip'])) {
            $tags[] = 'IP:'.$this->input['ip'];
        }

        return $tags;
    }

    public function handle(): void
    {
        $this->project = Project::withoutGlobalScope('team')->findOrFail(Context::get('project_id'));

        auth()->setUser($this->project);
    }

    protected function resolveVisitorHash(): void
    {
        // Pulled even when null: the key must never reach fill(), the stats tables have no such column.
        $visitorHash = Arr::pull($this->input, 'visitor_hash');

        if ($visitorHash !== null) {
            $this->input['stats_visitor_id'] = StatsVisitor::where('visitor_hash', $visitorHash)->first()?->id;
        }
    }
}
