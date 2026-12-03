<?php

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('covers every visitor dimension with the index of the grouped cards', function (): void {
    $dimensions = collect(Schema::getColumnListing('stats_visitors'))
        ->filter(fn (string $column): bool => Str::startsWith($column, 'stats_') && Str::endsWith($column, '_id'));

    $index = collect(Schema::getIndexes('stats_visitors'))
        ->firstWhere('name', 'stats_visitors_team_id_project_id_time_dimensions_index');

    expect($index)->not->toBeNull()
        ->and($dimensions)->not->toBeEmpty()
        ->and($dimensions->push('id')->diff($index['columns'])->values()->all())->toBe([]);
});
