<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DiocesanReminderDigestNotification extends Notification
{
    /**
     * @param  array<int, array{title: string, subject_label: string, assignee_name: ?string, due_date: string}>  $overdueTasks
     * @param  array<int, array{contact_name: string, name: string, expires_date: string, days_remaining: int}>  $expiringCertifications
     */
    public function __construct(
        public readonly string $dioceseName,
        public readonly array $overdueTasks,
        public readonly array $expiringCertifications,
        public readonly int $pendingVerificationsCount,
        public readonly int $windowDays = 60,
        public readonly bool $personalOnly = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $parts = [];
        $taskCount = count($this->overdueTasks);
        $certCount = count($this->expiringCertifications);

        if ($taskCount > 0) {
            $parts[] = $taskCount.' overdue '.($taskCount === 1 ? 'task' : 'tasks');
        }
        if ($certCount > 0) {
            $parts[] = $certCount.' expiring '.($certCount === 1 ? 'certification' : 'certifications');
        }
        if ($this->pendingVerificationsCount > 0) {
            $parts[] = $this->pendingVerificationsCount.' pending '.($this->pendingVerificationsCount === 1 ? 'verification' : 'verifications');
        }

        $prefix = $this->personalOnly ? 'Assigned Tasks Reminder' : 'Daily Digest';
        $subject = "[{$this->dioceseName}] {$prefix}: ".(implode(', ', $parts) ?: 'Action Required');

        $mail = (new MailMessage)
            ->subject($subject)
            ->greeting("Hello {$notifiable->name},")
            ->line(
                $this->personalOnly
                    ? "Here are your overdue tasks in {$this->dioceseName}:"
                    : "Here is your diocesan compliance and follow-up digest for {$this->dioceseName}:"
            );

        if ($taskCount > 0) {
            $mail->line('**Overdue Tasks ('.$taskCount.')**');
            foreach (array_slice($this->overdueTasks, 0, 15) as $task) {
                $assignee = $task['assignee_name'] ? " — {$task['assignee_name']}" : '';
                $mail->line("• {$task['title']} ({$task['subject_label']}) — Due {$task['due_date']}{$assignee}");
            }
            if ($taskCount > 15) {
                $remaining = $taskCount - 15;
                $mail->line("…and {$remaining} more overdue tasks.");
            }
        }

        if ($certCount > 0) {
            $mail->line("**Certifications Expiring Within {$this->windowDays} Days ({$certCount})**");
            foreach (array_slice($this->expiringCertifications, 0, 15) as $cert) {
                $dayWord = $cert['days_remaining'] === 1 ? 'day' : 'days';
                $mail->line("• {$cert['contact_name']} — {$cert['name']} (expires {$cert['expires_date']}, {$cert['days_remaining']} {$dayWord})");
            }
            if ($certCount > 15) {
                $remaining = $certCount - 15;
                $mail->line("…and {$remaining} more expiring certifications.");
            }
        }

        if ($this->pendingVerificationsCount > 0) {
            $label = $this->pendingVerificationsCount === 1 ? 'item' : 'items';
            $mail->line("**Verification Queue:** {$this->pendingVerificationsCount} pending {$label} awaiting review.");
        }

        $mail->action('Open Dashboard', route('dashboard'))
            ->line('All dates are displayed in US month-day-year (MM/DD/YYYY) format.');

        return $mail;
    }
}
