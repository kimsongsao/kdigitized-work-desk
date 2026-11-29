<?php

namespace App\Models;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\TaskFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['title', 'description', 'status', 'priority', 'story_points', 'planned_hours', 'remaining_hours', 'assignee_id', 'milestone_id', 'ticket_id', 'due_date'])]
class Task extends Model
{
    /** @use HasFactory<TaskFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'todo',
        'priority' => 'medium',
        'position' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => TaskStatus::class,
            'priority' => TicketPriority::class,
            'due_date' => 'date',
            'position' => 'integer',
            'story_points' => 'integer',
            'planned_hours' => 'float',
            'remaining_hours' => 'float',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Keep the start and completion times and the remaining hours in step with the status,
     * and record every change to the remaining hours for the hours burndown.
     *
     * Remaining hours start at the planned hours, drop to zero when the task is done,
     * and go back to the plan when a finished task is reopened.
     */
    protected static function booted(): void
    {
        static::saving(function (Task $task): void {
            if ($task->remaining_hours === null && $task->planned_hours !== null && ($task->isDirty('planned_hours') || ! $task->exists)) {
                $task->remaining_hours = $task->planned_hours;
            }

            if (! $task->isDirty('status')) {
                return;
            }

            $task->completed_at = $task->status === TaskStatus::Done ? now() : null;
            $task->started_at = match ($task->status) {
                TaskStatus::Todo => null,
                TaskStatus::InProgress, TaskStatus::InReview => $task->started_at ?? now(),
                TaskStatus::Done => $task->started_at,
            };

            if ($task->status === TaskStatus::Done && $task->remaining_hours !== null) {
                $task->remaining_hours = 0;
            } elseif ($task->getOriginal('status') === TaskStatus::Done && $task->exists && (float) $task->remaining_hours === 0.0 && ! $task->isDirty('remaining_hours')) {
                $task->remaining_hours = $task->planned_hours;
            }
        });

        static::saved(function (Task $task): void {
            $changed = $task->wasRecentlyCreated ? $task->remaining_hours !== null : $task->wasChanged('remaining_hours');

            if ($changed) {
                $task->hourSnapshots()->create(['remaining_hours' => $task->remaining_hours ?? 0, 'recorded_at' => now()]);
            }
        });
    }

    /**
     * Get the history of the task's remaining hours.
     *
     * @return HasMany<TaskHourSnapshot, $this>
     */
    public function hourSnapshots(): HasMany
    {
        return $this->hasMany(TaskHourSnapshot::class);
    }

    /**
     * Get the project the task belongs to.
     *
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * Get the milestone the task counts towards.
     *
     * @return BelongsTo<Milestone, $this>
     */
    public function milestone(): BelongsTo
    {
        return $this->belongsTo(Milestone::class);
    }

    /**
     * Get the help desk ticket the task was raised for.
     *
     * @return BelongsTo<Ticket, $this>
     */
    public function ticket(): BelongsTo
    {
        return $this->belongsTo(Ticket::class);
    }

    /**
     * Get the person who created the task.
     *
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id');
    }

    /**
     * Get the person working on the task.
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    /**
     * Get the discussion on the task.
     *
     * @return HasMany<TaskComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(TaskComment::class);
    }

    /**
     * Determine if the task is not done and its due date has passed.
     */
    public function isOverdue(): bool
    {
        return $this->status !== TaskStatus::Done && $this->due_date?->endOfDay()->isPast() === true;
    }

    /**
     * Scope the query to tasks that are not done yet.
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', '!=', TaskStatus::Done);
    }

    /**
     * Scope the query to open tasks whose due date has passed.
     */
    #[Scope]
    protected function overdue(Builder $query): void
    {
        $query->open()->whereDate('due_date', '<', today());
    }
}
