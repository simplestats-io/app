<?php

namespace App\Filament\Pages;

use App\Models\Team;
use App\Services\RecommendationService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Work list for the manual recommendation rewards: once a recommended team paid, grant the
 * recommender a free month in Paddle (discount on their next renewal) and mark it here.
 */
class Recommendations extends Page implements HasTable
{
    use InteractsWithTable;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-gift';

    protected static ?string $navigationLabel = 'Recommendations';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Recommendations';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Team::query()
                ->whereNotNull('recommended_by_team_id')
                ->with(['billingOwner', 'recommendedBy.billingOwner'])
                ->addSelect(['first_paid_at' => RecommendationService::paidTransactions('teams.user_id')->selectRaw('MIN(billed_at)')]))
            ->description('A recommender earns one free month per recommended team that paid (two for a yearly plan), at most '.config('app.recommendation.max_months_per_year').' per year. Grant it in Paddle, then mark it here.')
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('billingOwner.email')->label('Recommended owner')->description(fn (Team $record): string => $record->name)->searchable(),
                TextColumn::make('recommendedBy.billingOwner.email')->label('Recommender')->description(fn (Team $record): string => (string) $record->recommendedBy?->name),
                TextColumn::make('created_at')->label('Signed up')->date()->sortable(),
                TextColumn::make('first_paid_at')->label('First payment')->date()->placeholder('not paid yet'),
                TextColumn::make('recommendation_rewarded_at')->label('Rewarded')->date()->placeholder('open'),
            ])
            ->recordActions([
                Action::make('markRewarded')
                    ->label('Mark rewarded')
                    ->requiresConfirmation()
                    ->visible(fn (Team $record): bool => $record->recommendation_rewarded_at === null && $record->getAttribute('first_paid_at') !== null)
                    ->action(fn (Team $record): bool => $record->touch('recommendation_rewarded_at')),
            ]);
    }
}
