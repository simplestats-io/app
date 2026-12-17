<?php

namespace App\Enums;

use LaracraftTech\LaravelUsefulAdditions\Traits\UsefulEnums;

enum RecommendationHintType: string
{
    use UsefulEnums;

    case INVITE = 'invite';
    case WELCOME = 'welcome';
    case SHARE = 'share';

    public function title(): string
    {
        return ucfirst($this->value);
    }

    /**
     * @return list<array{id: string, name: string}>
     */
    public static function toOptions(): array
    {
        return collect(self::cases())->map(fn (RecommendationHintType $type): array => [
            'id' => $type->value,
            'name' => $type->title(),
        ])->values()->all();
    }

    public function hiddenSetting(): string
    {
        return match ($this) {
            self::INVITE => 'hideRecommendationInvite',
            self::WELCOME => 'hideRecommendationWelcome',
            self::SHARE => 'hideRecommendationShare',
        };
    }
}
