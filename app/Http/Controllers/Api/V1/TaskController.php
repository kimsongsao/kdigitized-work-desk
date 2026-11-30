<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Http\Resources\TaskResource;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Notifications\TaskAssigned;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class TaskController extends Controller
{
    /**
     * List the tasks of a project.
     */
    public function index(Request $request, Project $project): AnonymousResourceCollection
    {
        Gate::authorize('view', $project);

        $filters = $this->validateFilters($request, [
            'assignee' => ['nullable', 'regex:/^(me|unassigned|\d+)$/'],
            'milestone' => ['nullable', 'regex:/^(none|\d+)$/'],
        ]);
        $assignee = $filters['assignee'] ?? null;
        $milestone = $filters['milestone'] ?? null;

        $tasks = $this->filtered($project->tasks(), $filters)
            ->when($assignee === 'me', fn ($query) => $query->whereBelongsTo($request->user(), 'assignee'))
            ->when($assignee === 'unassigned', fn ($query) => $query->whereNull('assignee_id'))
            ->when(is_numeric($assignee), fn ($query) => $query->where('assignee_id', (int) $assignee))
            ->when($milestone === 'none', fn ($query) => $query->whereNull('milestone_id'))
            ->when(is_numeric($milestone), fn ($query) => $query->where('milestone_id', (int) $milestone))
            ->with(['assignee.role', 'milestone'])
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return TaskResource::collection($tasks);
    }

    /**
     * List the tasks assigned to the current user across their projects.
     */
    public function mine(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Project::class);

        $filters = $this->validateFilters($request);

        $tasks = $this->filtered(Task::query(), $filters)
            ->whereBelongsTo($request->user(), 'assignee')
            ->whereHas('project', fn (Builder $query) => $query->visibleTo($request->user()))
            ->with(['project', 'assignee.role', 'milestone'])
            ->paginate($request->integer('per_page', 25))
            ->withQueryString();

        return TaskResource::collection($tasks);
    }

    /**
     * Add a task to a project.
     */
    public function store(StoreTaskRequest $request, Project $project): TaskResource
    {
        $task = new Task($request->safe()->except('ticket'));
        $task->project()->associate($project);
        $task->creator()->associate($request->user());
        $task->position = $project->tasks()->where('status', $task->status)->max('position') + 1;
        $task->save();

        $this->notifyAssignee($task, $request->user());

        return TaskResource::make($this->loadDetails($task));
    }

    /**
     * Show a task with its discussion.
     */
    public function show(Task $task): TaskResource
    {
        Gate::authorize('view', $task->project);

        return TaskResource::make($this->loadDetails($task));
    }

    /**
     * Update a task. Remaining hours and start/finish times follow the status, as on the web.
     */
    public function update(UpdateTaskRequest $request, Task $task): TaskResource
    {
        $task->fill($request->safe()->except('ticket'));

        if ($task->isDirty('status')) {
            $task->position = $task->project->tasks()->where('status', $task->status)->max('position') + 1;
        }

        $assigneeChanged = $task->isDirty('assignee_id');
        $task->save();

        if ($assigneeChanged) {
            $this->notifyAssignee($task, $request->user());
        }

        return TaskResource::make($this->loadDetails($task));
    }

    /**
     * Delete a task.
     */
    public function destroy(Task $task): Response
    {
        Gate::authorize('deleteTask', [$task->project, $task]);

        $task->delete();

        return response()->noContent();
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function validateFilters(Request $request, array $extra = []): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'open' => ['nullable', 'boolean'],
            'overdue' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            ...$extra,
        ]);
    }

    /**
     * Apply the shared filters and the web app's ordering: open work first, soonest due first.
     *
     * @param  array<string, mixed>  $filters
     */
    private function filtered($query, array $filters)
    {
        return $query
            ->withCount('comments')
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->whereLike('title', "%{$search}%"))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when(filter_var($filters['open'] ?? false, FILTER_VALIDATE_BOOLEAN), fn ($query) => $query->open())
            ->when(filter_var($filters['overdue'] ?? false, FILTER_VALIDATE_BOOLEAN), fn ($query) => $query->overdue())
            ->orderByRaw("case when status = 'done' then 1 else 0 end")
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->latest('id');
    }

    private function loadDetails(Task $task): Task
    {
        return $task->load(['project', 'milestone', 'ticket', 'assignee.role', 'creator.role', 'comments.author.role'])
            ->loadCount('comments');
    }

    private function notifyAssignee(Task $task, User $assignedBy): void
    {
        if ($task->assignee && ! $task->assignee->is($assignedBy)) {
            $task->assignee->notify(new TaskAssigned($task, $assignedBy));
        }
    }
}
