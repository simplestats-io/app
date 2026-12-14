<?php

namespace App\Notifications;

use App\Concerns\RetriesDelivery;
use App\Models\User;
use App\Services\RecommendationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Lang;

class WelcomeMailNotification extends Notification implements ShouldQueue
{
    use Queueable, RetriesDelivery;

    public function __construct(
        public User $user
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @param  mixed  $notifiable
     */
    public function via($notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     *
     * @param  mixed  $notifiable
     * @return MailMessage
     */
    public function toMail($notifiable)
    {
        $appName = config('app.name');
        $subject = Lang::get('Welcome to :app_name!', ['app_name' => $appName]);

        $discountCode = resolve(RecommendationService::class)->welcomeDiscountCode($this->user);

        return (new MailMessage)
            ->subject($subject)
            ->greeting(Lang::get('Hi :user_name,', ['user_name' => $this->user->name]))
            ->line(Lang::get('Welcome to :app_name! We\'re thrilled to have you with us.', ['app_name' => $appName]))
            ->when($discountCode !== null, fn (MailMessage $mail): MailMessage => $mail->line(Lang::get('Since you joined through a recommendation, your first month on a monthly plan is free: pick a plan [here](:plans) and enter the code **:code** at checkout.', [
                'plans' => route('spark.portal'),
                'code' => $discountCode,
            ])))
            ->line(Lang::get('If you have any questions or need assistance with getting started, we\'re just an email away. Feel free to reply [here](:support) or schedule a quick call with us using the following link: [Calendly](:call).', [
                'support' => 'https://tawk.to/chat/6601f04ea0c6737bd124880f/1hprp5d8g',
                'call' => 'https://calendly.com/simplestats/30min',
            ]))
            ->line(Lang::get('In the meantime, here\'s a quick start guide to help you set up :app_name right away: [Quick Start Guide](:guide).', [
                'app_name' => $appName,
                'guide' => config('app.url').'/docs/installation.html',
            ]))
            ->line(Lang::get('You can find your API token [here](:api_token) under: **Your Projects** > **Manage API Token**.', [
                'api_token' => route('projects.index'),
            ]));
    }
}
