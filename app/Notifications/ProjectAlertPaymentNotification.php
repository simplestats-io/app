<?php

namespace App\Notifications;

use App\Concerns\DescribesStatsOrigin;
use App\Models\Project;
use App\Models\StatsPayment;
use App\Models\StatsUser;
use App\Models\StatsVisitor;
use App\Models\UserNotification;
use App\Services\StatsService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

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
        /** @var Project $project */
        $project = $this->notification->notifiable;
        $projectName = $project->name;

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
                'projectDomain' => $project->domain,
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
