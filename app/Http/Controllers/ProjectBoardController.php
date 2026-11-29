<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Http\Requests\MoveTasksRequest;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectBoardController extends Controller
{
    /**
     * Show the project's tasks as a board with one column per status.
     */
    public function show(Request $request, Project $project): View
    {
        Gate::authorize('view', $project);

        $assignee = $request->query('assignee');
        $milestone = $request->query('milestone');

        $tasks = $project->tasks()
            ->with(['assignee', 'milestone'])
            ->withCount('comments')
            ->when($assignee === 'me', fn ($query) => $query->whereBelongsTo($request->user(), 'assignee'))
            ->when($assignee === 'unassigned', fn ($query) => $query->whereNull('assignee_id'))
            ->when(is_numeric($assignee), fn ($query) => $query->where('assignee_id', (int) $assignee))
            ->when($milestone === 'none', fn ($query) => $query->whereNull('milestone_id'))
            ->when(is_numeric($milestone), fn ($query) => $query->where('milestone_id', (int) $milestone))
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Task $task) => $task->status->value);

        return view('projects.board', [
            'project' => $project->load(['owner', 'members']),
            'columns' => collect(TaskStatus::cases())->mapWithKeys(fn (TaskStatus $status) => [$status->value => [
                'status' => $status,
                'tasks' => $tasks->get($status->value, collect()),
            ]]),
            'milestones' => $project->milestones()->get(),
            'filters' => ['assignee' => $assignee, 'milestone' => $milestone],
        ]);
    }

    /**
     * Save a board column after a task was dragged into or within it.
     */
    public function update(MoveTasksRequest $request, Project $project): JsonResponse
    {
        $status = $request->enum('status', TaskStatus::class);

        DB::transaction(function () use ($request, $project, $status): void {
            foreach ($request->validated('tasks') as $position => $taskId) {
                $task = $project->tasks()->findOrFail($taskId);
                $task->status = $status;
                $task->position = $position;
                $task->save();
            }
        });

        return response()->json([
            'message' => __('Board saved.'),
            'progress' => $project->progress(),
        ]);
    }
}
