<?php

namespace App\Services;

use SimpleStatsIo\LaravelClient\PaymentProviders\CashierPaddle;

/**
 * Tracks the app's own Paddle payments (refunds included). Paddle names the products
 * "Business Subscription", the stats have always used the Spark plan name ("Business"),
 * so the MRR split by plan keeps one name per plan.
 */
class SparkPaddlePaymentProvider extends CashierPaddle
{
    public function __construct(protected SubscriptionService $subscriptionService) {}

    protected function planName(array $data, ?string $priceId): ?string
    {
        return $this->subscriptionService->planForPriceId($priceId) ?? parent::planName($data, $priceId);
    }
}
