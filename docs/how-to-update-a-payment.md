---
description: "Update payments already tracked in SimpleStats, for example after status changes, refunds or chargebacks."
---

# How to update an already tracked payment

::: tip
Before continue, make sure to get familiar with the [How to track new payment](how-to-track-a-new-payment.md) documentation!
:::

There are several scenarios in which updating a previously tracked payment might be necessary. Below are a few examples:

:::info
For this guide, lets assume your model which holds your payment data is called `Transaction`.
:::

## Listen for Changes

Consider a scenario where a `Transaction` has been marked as "completed" and successfully tracked. If now for any reason, the `total` of the transaction changes subsequently, it is essential to update this information in _SimpleStats_ to maintain accurate records. For this you can listen for any changes made to your `Transaction` model by listing the fields in the `watchTrackingFields` method.

To update the `gross` and `net` on our site, when your model's `total` changes, the implementation might look as follows:

```php
use SimpleStatsIo\LaravelClient\Contracts\TrackablePaymentWithCondition;

class Transaction extends Model implements TrackablePaymentWithCondition
{
    //..
    
    /**
     * The gross amount of the payment in cents ($1 = 100 Cent).
     */
    public function getTrackingGross(): float
    {
        return $this->total;
    }

    /**
     * The net amount of the payment in cents ($1 = 100 Cent).
     */
    public function getTrackingNet(): float
    {
        return $this->total - $this->tax;
    }
    
    /**
     * The condition that should be fulfilled in order to track the payment.
     */
    public function passTrackingCondition(): bool
    {
        return $this->status === 'completed';
    }

    /**
     * The field(s) we should watch for changes to recheck the condition.
     */
    public function watchTrackingFields(): array
    {
        return ['status', 'total'];
    }
    //..
}
```

Congrats, now if the `total` of the `Transaction` changes and the `status` is "completed", the payment will be updated on our side.

## Handling Refunds and Chargebacks

_SimpleStats_ only sees what changes on your model. Whenever the state or the amount of a payment changes at your payment provider (a refund, a chargeback, a correction), it is up to you to reflect that change in the model. Many payment packages only store the payment once and do not process refunds, so a refund never reaches the model unless you write it there yourself.

The pattern is the same for every provider:

1. Listen for the refund webhook of your payment provider.
2. Store the amount that is left in columns of your own, e.g. `refunded_total`. Do not overwrite columns your payment package manages: it may write the original amount back on its next webhook and undo your refund.
3. Read these columns in your tracking methods and watch them.

```php
// 1. In your webhook handling (pseudo code, the event and payload depend on your provider)
Event::listen(function (YourProviderWebhookReceived $event) {
    if ($event->isRefund()) {
        $payment = Transaction::firstWhere('provider_id', $event->paymentId());

        $payment?->update([
            // the amount after ALL refunds, partial refunds add up
            'refunded_total' => $event->amountLeft(),
            'refunded_tax' => $event->taxLeft(),
        ]);
    }
});
```

```php
// 2. and 3. In your model
use SimpleStatsIo\LaravelClient\Contracts\TrackablePaymentWithCondition;

class Transaction extends Model implements TrackablePaymentWithCondition
{
    // ...

    /**
     * The gross amount of the payment in cents ($1 = 100 Cent).
     */
    public function getTrackingGross(): float
    {
        return $this->refunded_total ?? $this->total;
    }

    /**
     * The net amount of the payment in cents ($1 = 100 Cent).
     */
    public function getTrackingNet(): float
    {
        return ($this->refunded_total ?? $this->total) - ($this->refunded_tax ?? $this->tax);
    }

    /**
     * The condition that should be fulfilled in order to track the payment.
     */
    public function passTrackingCondition(): bool
    {
        return $this->status === 'completed' || $this->refunded_total !== null;
    }

    /**
     * The field(s) we should watch for changes to recheck the condition.
     */
    public function watchTrackingFields(): array
    {
        return ['status', 'refunded_total', 'refunded_tax'];
    }
    // ...
}
```

When a tracked payment arrives with a `gross` of `0`, _SimpleStats_ removes it. A fully refunded payment then no longer counts as revenue, paying user or active subscription. A partial refund updates the payment to the amount that is left.

A few things that often go wrong:

- **The condition must still pass after the refund.** Many payment packages change the status on a refund (e.g. to "refunded"). If `passTrackingCondition()` only accepts "completed", the update is never sent and the refund is lost.
- **Track the amount that is left, not the refunded amount.** Many webhooks only carry the amount of the single refund. With several partial refunds you have to add them up, or fetch the payment from your provider's API to read its current amount.
- **The refund webhook can arrive before the payment is stored.** Handle it in a queued job that retries later when the payment is not there yet.

::: tip Using a supported payment package?
The [payment providers](payment-providers.md) track payments and refunds without any code, so you do not need any of this.
:::

This mechanism provides extensive control over the actions triggered by changes in certain states within your model. Utilize this flexibility to implement the required logic according to **your specific needs** - the implementation details are entirely at your discretion!
