<?php

namespace App\Notifications;

use App\Models\Task;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class TaskAssigned extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Task $task, public User $assignedBy) {}

    /**
     * Get the notification's delivery channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * Get the mail representation of the notification.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('[:project] Task assigned to you: :title', ['project' => $this->task->project->name, 'title' => $this->task->title]))
            ->line($this->message())
            ->action(__('View task'), route('tasks.show', $this->task));
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'task_id' => $this->task->id,
            'subject' => $this->task->title,
            'message' => $this->message(),
            'url' => route('tasks.show', $this->task),
            'icon' => 'ti-checkbox',
        ];
    }

    /**
     * Get the human readable message.
     */
    private function message(): string
    {
        return __(':name assigned you a task in :project.', ['name' => $this->assignedBy->name, 'project' => $this->task->project->name]);
    }
}
