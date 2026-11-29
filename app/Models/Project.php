<?php

namespace App\Models;

use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Models\Concerns\BelongsToOrganization;
use Database\Factories\ProjectFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'status', 'color', 'owner_id', 'team_id', 'start_date', 'due_date'])]
class Project extends Model
{
    /** @use HasFactory<ProjectFactory> */
    use BelongsToOrganization, HasFactory;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'planning',
        'color' => 'blue',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProjectStatus::class,
            'start_date' => 'date',
            'due_date' => 'date',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Stamp the completion time when the project is completed, and clear it when it is reopened.
     */
    protected static function booted(): void
    {
        static::saving(function (Project $project): void {
            if ($project->isDirty('status')) {
                $project->completed_at = $project->status === ProjectStatus::Completed ? now() : null;
            }
        });
    }

    /**
     * Get the person responsible for delivering the project.
     *
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /**
     * Get the team the project belongs to.
     *
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Get the people working on the project.
     *
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withTimestamps();
    }

    /**
     * Get the milestones of the project, the earliest deadline first.
     *
     * @return HasMany<Milestone, $this>
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class)->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id');
    }

    /**
     * Get the tasks of the project.
     *
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * Determine if the user owns the project or is one of its members.
     */
    public function hasMember(User $user): bool
    {
        return $this->owner_id === $user->id || $this->members()->whereKey($user->id)->exists();
    }

    /**
     * Determine if the project is still open and its due date has passed.
     */
    public function isOverdue(): bool
    {
        return $this->status->isOpen() && $this->due_date?->endOfDay()->isPast() === true;
    }

    /**
     * Get the share of tasks that are done, from 0 to 100.
     *
     * Uses the counts loaded by withTaskCounts() when they are present.
     */
    public function progress(): int
    {
        $total = $this->tasks_count ?? $this->tasks()->count();
        $done = $this->done_tasks_count ?? $this->tasks()->where('status', TaskStatus::Done)->count();

        return $total > 0 ? (int) floor($done / $total * 100) : ($this->status === ProjectStatus::Completed ? 100 : 0);
    }

    /**
     * Scope the query to projects the given user may see.
     */
    #[Scope]
    protected function visibleTo(Builder $query, User $user): void
    {
        if ($user->hasPermission(Permission::ProjectsManage)) {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereBelongsTo($user, 'owner')
            ->orWhereHas('members', fn (Builder $query) => $query->whereKey($user->id)));
    }

    /**
     * Scope the query to projects that are still being planned or worked on.
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereIn('status', ProjectStatus::open());
    }

    /**
     * Load the total, done and overdue task counts used for progress.
     */
    #[Scope]
    protected function withTaskCounts(Builder $query): void
    {
        $query->withCount([
            'tasks',
            'tasks as done_tasks_count' => fn (Builder $query) => $query->where('status', TaskStatus::Done),
            'tasks as overdue_tasks_count' => fn (Builder $query) => $query->overdue(),
        ]);
    }
}
