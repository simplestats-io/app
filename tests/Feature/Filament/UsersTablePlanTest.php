<?php

use App\Filament\Resources\Users\Pages\ListUsers;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->skipUnlessSaas();

    $this->actingAs(User::factory()->create(['is_admin' => true]));
});

function subscribeToPaidPlan(User $user, string $status): string
{
    $plan = config('spark.billables.user.plans')[1];

    $subscription = $user->subscriptions()->create([
        'type' => 'default',
        'paddle_id' => 'sub_'.$status.'_'.$user->id,
        'status' => $status,
        'ends_at' => $status === 'canceled' ? now()->subDay() : null,
    ]);

    $subscription->items()->create([
        'product_id' => 'pro_test',
        'price_id' => $plan['monthly_id'],
        'status' => $status,
        'quantity' => 1,
    ]);

    return $plan['name'];
}

it('shows the paid plan only while the subscription is valid', function (): void {
    $activeUser = User::factory()->create();
    $paidPlan = subscribeToPaidPlan($activeUser, 'active');

    $canceledUser = User::factory()->create();
    subscribeToPaidPlan($canceledUser, 'canceled');

    Livewire::test(ListUsers::class)
        ->assertTableColumnStateSet('subscription_plan', $paidPlan, $activeUser)
        ->assertTableColumnStateSet('subscription_plan', 'Free', $canceledUser)
        ->sortTable('subscription_plan', 'desc')
        ->assertCanSeeTableRecords([$activeUser, $canceledUser], inOrder: true);
});
