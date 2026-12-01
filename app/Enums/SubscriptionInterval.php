<?php

namespace App\Enums;

use LaracraftTech\LaravelUsefulAdditions\Traits\UsefulEnums;
use SimpleStatsIo\PhpClient\Rules\SubscriptionInterval as SharedSubscriptionInterval;

enum SubscriptionInterval: string
{
    use UsefulEnums;

    case MONTH = 'month';
    case QUARTER = 'quarter';
    case YEAR = 'year';

    /**
     * The length of one billing period in months. A subscription stays active for this
     * long after its latest payment (plus grace), and its net divided by this is its
     * monthly amount.
     */
    public function months(): int
    {
        return SharedSubscriptionInterval::from($this->value)->months();
    }

    public static function toOptions(): array
    {
        return collect(self::cases())->map(fn (SubscriptionInterval $interval): array => [
            'id' => $interval->value,
            'name' => $interval->title(),
        ])->values()->all();
    }

    public function title(): string
    {
        return ucfirst($this->value);
    }
}
