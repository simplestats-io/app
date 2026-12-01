<?php

namespace App\Mail;

use App\Concerns\RetriesDelivery;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SubscriptionPastDue extends Mailable implements ShouldQueue
{
    use Queueable, RetriesDelivery, SerializesModels;

    public function __construct(
        public User $user,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your payment for '.config('app.name').' failed',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.subscription-past-due',
        );
    }
}
