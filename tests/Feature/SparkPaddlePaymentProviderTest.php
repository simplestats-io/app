<?php

use App\Models\Transaction;
use App\Models\User;
use App\Services\SparkPaddlePaymentProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use SimpleStatsIo\LaravelClient\PaymentProviders\PaymentProviders;

beforeEach(function (): void {
    $this->skipUnlessSaas();
});

it('tracks the app payments through the paddle provider', function (): void {
    expect(PaymentProviders::configured())->toBe(SparkPaddlePaymentProvider::class)
        ->and(config('simplestats-client.tracking_types.payment.model'))->toBeNull();
});

// Cashier::fake() in the TestCase swallows the Cashier events, so track() is called directly.
it('tracks the spark plan name instead of the paddle product name', function (): void {
    $plan = config('spark.billables.user.plans.1');
    $user = User::factory()->create();
    $transaction = Transaction::create([
        'billable_type' => $user->getMorphClass(),
        'billable_id' => $user->getKey(),
        'paddle_id' => 'txn_spark_plan',
        'status' => Transaction::STATUS_COMPLETED,
        'total' => '1190',
        'tax' => '190',
        'currency' => 'EUR',
        'billed_at' => '2026-11-20 10:00:00',
    ]);

    resolve(SparkPaddlePaymentProvider::class)->track($transaction, [
        'currency_code' => 'EUR',
        'billed_at' => '2026-11-20T10:00:00.000000Z',
        'items' => [['price' => ['id' => $plan['monthly_id'], 'billing_cycle' => ['interval' => 'month', 'frequency' => 1]]]],
        'details' => [
            'totals' => ['total' => '1190', 'tax' => '190'],
            'adjusted_totals' => ['total' => '595', 'tax' => '95'],
            'line_items' => [['price_id' => $plan['monthly_id'], 'product' => ['name' => $plan['name'].' Subscription']]],
        ],
    ]);

    Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'stats-payment')
        && $request['id'] === $transaction->getKey()
        && $request['subscription_plan'] === $plan['name']
        && $request['subscription_interval'] === 'month'
        && $request['gross'] == 595
        && $request['net'] == 500);
});
