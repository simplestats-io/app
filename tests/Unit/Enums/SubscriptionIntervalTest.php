<?php

use App\Enums\SubscriptionInterval;
use SimpleStatsIo\PhpClient\Rules\SubscriptionInterval as SharedSubscriptionInterval;

// months() delegates by value, so a case only the app knows would throw at runtime.
test('the app enum has exactly the cases of the shared enum', function (): void {
    $values = fn (array $cases): array => collect($cases)->map->value->sort()->values()->all();

    expect($values(SubscriptionInterval::cases()))->toBe($values(SharedSubscriptionInterval::cases()));
});
