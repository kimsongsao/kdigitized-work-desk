<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Enums\TicketPriority;
use App\Http\Requests\StoreTaskRequest;
use App\Http\Requests\UpdateTaskRequest;
use App\Models\Project;
use App\Models\Task;
use App\Models\Ticket;
use App\Models\User;
use App\Notifications\TaskAssigned;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TaskController extends Controller
{
    /**
     * List the project's tasks with filters.
     */
    public function index(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(TaskStatus::class)],
            'assignee' => ['nullable', 'string', 'max:20'],
            'milestone' => ['nullable', 'string', 'max:20'],
            'overdue' => ['nullable', 'boolean'],
        ]);
        $assignee = $filters['assignee'] ?? null;
        $milestone = $filters['milestone'] ?? null;

        $tasks = $project->tasks()
            ->with(['assignee', 'milestone'])
            ->withCount('comments')
            ->when($filters['q'] ?? null, fn ($query, string $search) => $query->whereLike('title', "%{$search}%"))
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($assignee === 'me', fn ($query) => $query->whereBelongsTo($request->user(), 'assignee'))
            ->when($assignee === 'unassigned', fn ($query) => $query->whereNull('assignee_id'))
            ->when(is_numeric($assignee), fn ($query) => $query->where('assignee_id', (int) $assignee))
            ->when($milestone === 'none', fn ($query) => $query->whereNull('milestone_id'))
            ->when(is_numeric($milestone), fn ($query) => $query->where('milestone_id', (int) $milestone))
            ->when($request->boolean('overdue'), fn ($query) => $query->overdue())
            ->orderByRaw("case when status = 'done' then 1 else 0 end")
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('tasks.index', [
            'project' => $project,
            'tasks' => $tasks,
            'filters' => $filters,
            'people' => $this->peopleOf($project),
            'milestones' => $project->milestones()->get(),
        ]);
    }

    /**
     * Show the form for adding a task, optionally for a help desk ticket.
     */
    public function create(Request $request, Project $project): View
    {
        Gate::authorize('work', $project);

        $ticket = $request->integer('ticket') ? Ticket::find($request->integer('ticket')) : null;

        return $this->form($project, new Task([
            'status' => TaskStatus::tryFrom((string) $request->query('status')) ?? TaskStatus::Todo,
            'priority' => $ticket?->priority ?? TicketPriority::Medium,
            'milestone_id' => $request->integer('milestone') ?: null,
            'title' => $ticket?->subject,
            'ticket_id' => $ticket && $request->user()->can('view', $ticket) ? $ticket->id : null,
        ]));
    }

    /**
     * Store a new task at the bottom of its board column.
     */
    public function store(StoreTaskRequest $request, Project $project): RedirectResponse
    {
        $task = new Task($request->safe()->except('ticket'));
        $task->project()->associate($project);
        $task->creator()->associate($request->user());
        $task->position = $project->tasks()->where('status', $task->status)->max('position') + 1;
        $task->save();

        $this->notifyAssignee($task, $request->user());

        return $request->boolean('stay')
            ? back()->with('status', __('Task added.'))
            : redirect()->route('tasks.show', $task)->with('status', __('Task added.'));
    }

    /**
     * Show the task with its discussion.
     */
    public function show(Task $task): View
    {
        Gate::authorize('view', $task->project);

        $task->load(['project.owner', 'project.members', 'milestone', 'ticket', 'assignee', 'creator', 'comments.author']);

        return view('tasks.show', [
            'task' => $task,
            'project' => $task->project,
            'people' => $this->peopleOf($task->project),
            'milestones' => $task->project->milestones()->get(),
        ]);
    }

    /**
     * Show the form for editing the task.
     */
    public function edit(Task $task): View
    {
        Gate::authorize('work', $task->project);

        return $this->form($task->project, $task);
    }

    /**
     * Update the task. Moving it to another status puts it at the bottom of that board column.
     */
    public function update(UpdateTaskRequest $request, Task $task): RedirectResponse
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

        return redirect()->to($request->input('redirect_to') === 'board' ? route('projects.board', $task->project) : route('tasks.show', $task))
            ->with('status', __('Task updated.'));
    }

    /**
     * Delete the task.
     */
    public function destroy(Task $task): RedirectResponse
    {
        Gate::authorize('deleteTask', [$task->project, $task]);

        $task->delete();

        return redirect()->route('projects.board', $task->project)->with('status', __('Task deleted.'));
    }

    /**
     * Let the new assignee know about the task, unless they assigned it to themselves.
     */
    private function notifyAssignee(Task $task, User $assignedBy): void
    {
        if ($task->assignee && ! $task->assignee->is($assignedBy)) {
            $task->assignee->notify(new TaskAssigned($task, $assignedBy));
        }
    }

    /**
     * Get the people a task in the project can be assigned to.
     *
     * @return Collection<int, User>
     */
    private function peopleOf(Project $project): Collection
    {
        return collect([$project->owner, ...$project->members])->filter()->unique('id')->sortBy('name')->values();
    }

    /**
     * Render the create/edit form.
     */
    private function form(Project $project, Task $task): View
    {
        $project->loadMissing(['owner', 'members']);

        return view('tasks.form', [
            'project' => $project,
            'task' => $task->loadMissing('ticket'),
            'people' => $this->peopleOf($project),
            'milestones' => $project->milestones()->get(),
        ]);
    }
}
