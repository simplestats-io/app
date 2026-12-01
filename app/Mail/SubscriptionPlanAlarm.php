<?php

namespace App\Mail;

use App\Concerns\RetriesDelivery;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SubscriptionPlanAlarm extends Mailable implements ShouldQueue
{
    use Queueable, RetriesDelivery, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(
        public User $teamOwner,
        public array $alarms,
    ) {}

    /**
     * Build the message.
     *
     * @return $this
     */
    public function build()
    {
        $subject = __('You have almost reached your tracking limit!');

        return $this->markdown('emails.subscription-plan-alarm')->subject($subject);
    }
}
