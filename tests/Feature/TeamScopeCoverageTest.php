<?php

use App\Concerns\HasTeamScope;
use App\Models\Membership;
use App\Models\TeamInvitation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

it('scopes every model of a table with a team_id column to the current team', function (): void {
    // Jetstream: invitations are accepted by users of another team, memberships are read through the team.
    $unscopedModels = [TeamInvitation::class, Membership::class];

    // Only read by the stats SQL builders, which add the team condition themselves.
    $tablesWithoutModel = ['stats_visitor_pages', 'stats_visitor_views'];

    $modelsByTable = collect(File::allFiles(app_path('Models')))
        ->map(fn (SplFileInfo $file): string => 'App\\Models\\'.Str::of($file->getRelativePathname())->beforeLast('.php')->replace('/', '\\'))
        ->filter(function (string $class): bool {
            try {
                return is_subclass_of($class, Model::class) && ! (new ReflectionClass($class))->isAbstract();
            } catch (Error) {
                // saas-only models extend classes that the self-hosted build does not install.
                return false;
            }
        })
        ->groupBy(fn (string $class): string => (new $class)->getTable());

    $teamTables = collect(Schema::getTables())
        ->pluck('name')
        ->filter(fn (string $table): bool => Schema::hasColumn($table, 'team_id'));

    $missing = $teamTables
        ->flatMap(function (string $table) use ($modelsByTable, $tablesWithoutModel, $unscopedModels): array {
            $models = $modelsByTable->get($table, collect());

            if ($models->isEmpty()) {
                return in_array($table, $tablesWithoutModel, true) ? [] : [$table.' => no model'];
            }

            return $models
                ->reject(fn (string $class): bool => in_array($class, $unscopedModels, true)
                    || in_array(HasTeamScope::class, class_uses_recursive($class), true))
                ->map(fn (string $class): string => $table.' => '.$class)
                ->all();
        })
        ->sort()
        ->values()
        ->all();

    expect($teamTables)->not->toBeEmpty()
        ->and($missing)->toBe([]);
});
