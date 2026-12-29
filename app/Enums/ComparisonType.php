<?php

namespace App\Enums;

use LaracraftTech\LaravelUsefulAdditions\Traits\UsefulEnums;

enum ComparisonType: string
{
    use UsefulEnums;

    case NO = '0';
    case PERIOD = 'period';
    case YEAR = 'year';

    /**
     * The retired "cycle" type lives on in bookmarked URLs and saved user filters.
     */
    public static function replaceRetired(mixed $value): mixed
    {
        return $value === 'cycle' ? self::PERIOD->value : $value;
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function toOptions(): array
    {
        return collect(self::cases())->map(fn (ComparisonType $type): array => [
            'id' => $type->value,
            'name' => $type->title(),
        ])->values()->all();
    }

    public function title(): string
    {
        return match ($this) {
            self::NO => 'No comparison',
            self::PERIOD => 'Previous period',
            self::YEAR => 'Year over year',
        };
    }
}
