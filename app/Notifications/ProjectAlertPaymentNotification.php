<?php

namespace App\Notifications;

use App\Helpers\MarkdownHelper;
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
                'originSentence' => $this->isFirstPayment ? $this->originSentence($statsPerson) : '',
            ]);

        $this->notification->update(['sent_at' => now()]);

        return $mail;
    }

    /**
     * Returned as Markdown with escaped values, the view prints it unescaped.
     */
    public function originSentence(StatsUser|StatsVisitor|null $statsPerson): string
    {
        $bold = fn (string $value): string => '**'.e(MarkdownHelper::escape($value)).'**';

        return match (true) {
            $statsPerson === null => '',
            $statsPerson->statsTrackCampaign !== null => ' from a customer who came through your '.$bold($statsPerson->statsTrackCampaign->name).' campaign',
            $statsPerson->statsTrackReferer !== null => ' from a customer who found you via '.$bold($statsPerson->statsTrackReferer->name),
            $statsPerson->statsTrackSource !== null => ' from a customer who came from '.$bold($statsPerson->statsTrackSource->name),
            // Without visitor tracking a missing referrer only means the origin is unknown,
            // and a lone utm_medium or utm_term is no direct visit either.
            ($statsPerson instanceof StatsVisitor || $statsPerson->stats_visitor_id !== null)
                && collect(['medium', 'term', 'content'])->every(fn (string $type): bool => $statsPerson->{"stats_track_{$type}_id"} === null) => ' from a customer who came to your site directly',
            default => '',
        };
    }
}
