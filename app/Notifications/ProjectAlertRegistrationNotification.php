<?php

namespace App\Notifications;

use App\Concerns\DescribesStatsOrigin;
use App\Models\Project;
use App\Models\StatsUser;
use App\Models\UserNotification;
use App\Services\StatsService;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ProjectAlertRegistrationNotification extends Notification
{
    use DescribesStatsOrigin;
    use Queueable;

    /**
     * Create a new notification instance.
     */
    public function __construct(
        public StatsUser $statsUser,
        public UserNotification $notification,
        public bool $isFirstRegistration = false,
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

        $subject = $this->isFirstRegistration
            ? '🎉 Your first registration came in on '.$projectName
            : '🎉 New registration on '.$projectName;
        $this->statsUser->load(StatsUser::statsRelations());

        $mail = (new MailMessage)
            ->subject($subject)
            ->markdown('emails.project-alert-registration', [
                'projectName' => $projectName,
                'projectDomain' => $project->domain,
                'statsUser' => $this->statsUser,
                'statsTypes' => StatsService::getStatsTypesFlatMap(),
                'isFirstRegistration' => $this->isFirstRegistration,
                'tracksPayments' => $this->statsUser->project->hasUsages([Project::USAGE_PAYMENTS]),
                'originSentence' => $this->isFirstRegistration ? $this->originSentence($this->statsUser, 'someone') : '',
            ]);

        $this->notification->update(['sent_at' => now()]);

        return $mail;
    }
}
