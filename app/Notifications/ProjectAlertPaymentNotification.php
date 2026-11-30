<?php

namespace App\Notifications;

use App\Concerns\DescribesStatsOrigin;
use App\Models\StatsPayment;
use App\Models\StatsUser;
use App\Models\StatsVisitor;
use App\Models\UserNotification;
use App\Services\StatsService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * currently we can't use ShouldQueue here because the notification is already triggered by a queued job,
 * and we would get issues with the unserialization of the StatsPayment model, cause of missing team context
 */
class ProjectAlertPaymentNotification extends Notification
{
    use DescribesStatsOrigin;
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public StatsPayment $statsPayment,
        public UserNotification $notification,
        public bool $isFirstPayment = false,
    ) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        $projectName = $this->notification->notifiable->name;

        $subject = $this->isFirstPayment
            ? '🎉 Your first payment came in on '.$projectName
            : '💵 New payment received on '.$projectName;
        if ($this->statsPayment->statsVisitor) {
            $this->statsPayment->statsVisitor->load(StatsVisitor::statsRelations());
        } elseif ($this->statsPayment->statsUser) {
            $this->statsPayment->statsUser->load(StatsUser::statsRelations());
        }

        $statsPerson = $this->statsPayment->statsVisitor ?? $this->statsPayment->statsUser;

        $mail = (new MailMessage)
            ->subject($subject)
            ->markdown('emails.project-alert-payment', [
                'projectName' => $projectName,
                'statsPerson' => $statsPerson,
                'statsTypes' => StatsService::getStatsTypesFlatMap(),
                'statsPayment' => $this->statsPayment,
                'isFirstPayment' => $this->isFirstPayment,
                'originSentence' => $this->isFirstPayment ? $this->originSentence($statsPerson, 'a customer') : '',
            ]);

        $this->notification->update(['sent_at' => now()]);

        return $mail;
    }
}
