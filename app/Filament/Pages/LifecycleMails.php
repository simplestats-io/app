<?php

namespace App\Filament\Pages;

use App\Services\LifecycleMailService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

class LifecycleMails extends Page implements HasTable
{
    use InteractsWithTable;

    protected static BackedEnum|string|null $navigationIcon = 'heroicon-o-envelope-open';

    protected static ?string $navigationLabel = 'Lifecycle Mails';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Lifecycle Mails';

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        $withRate = fn (int $state, array $record): string => $this->withRate($state, $record['sent']);

        return $table
            ->records(fn (LifecycleMailService $lifecycleMails): array => collect($lifecycleMails->stats())->keyBy('key')->all())
            ->description('Opens are not tracked (privacy, and Apple Mail preloads every image). Conversions count within 14 days of the mail, logins at any time after it.')
            ->columns([
                TextColumn::make('key')->label('Mail'),
                TextColumn::make('sent')->numeric(),
                TextColumn::make('clicked')
                    ->formatStateUsing($withRate),
                TextColumn::make('converted')
                    ->formatStateUsing($withRate)
                    ->description(fn (array $record): string => $record['goal']),
                TextColumn::make('unsubscribed')
                    ->formatStateUsing($withRate),
            ])
            ->paginated(false);
    }

    private function withRate(int $count, int $sent): string
    {
        return $sent > 0 ? sprintf('%d (%.1f%%)', $count, $count / $sent * 100) : (string) $count;
    }
}
