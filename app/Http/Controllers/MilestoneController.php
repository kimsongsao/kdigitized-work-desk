<?php

namespace App\Http\Controllers;

use App\Enums\TaskStatus;
use App\Http\Requests\StoreMilestoneRequest;
use App\Http\Requests\UpdateMilestoneRequest;
use App\Models\Milestone;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MilestoneController extends Controller
{
    /**
     * List the project's milestones as a roadmap.
     */
    public function index(Project $project): View
    {
        Gate::authorize('view', $project);

        return view('milestones.index', [
            'project' => $project,
            'milestones' => $project->milestones()
                ->with(['tasks' => fn ($query) => $query->with('assignee')->orderByRaw("case when status = 'done' then 1 else 0 end")->orderBy('due_date')])
                ->withCount([
                    'tasks',
                    'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
                ])
                ->get(),
            'unplannedCount' => $project->tasks()->whereNull('milestone_id')->count(),
        ]);
    }

    /**
     * Add a milestone to the project.
     */
    public function store(StoreMilestoneRequest $request, Project $project): RedirectResponse
    {
        $project->milestones()->create($request->validated());

        return redirect()->route('projects.milestones.index', $project)->with('status', __('Milestone added.'));
    }

    /**
     * Update the milestone, or mark it as reached or not.
     */
    public function update(UpdateMilestoneRequest $request, Milestone $milestone): RedirectResponse
    {
        if ($request->has('completed')) {
            $milestone->completed_at = $request->boolean('completed') ? now() : null;
        }

        $milestone->fill($request->safe()->except('completed'))->save();

        return redirect()->route('projects.milestones.index', $milestone->project_id)->with('status', __('Milestone updated.'));
    }

    /**
     * Delete the milestone. Its tasks stay in the project.
     */
    public function destroy(Milestone $milestone): RedirectResponse
    {
        Gate::authorize('update', $milestone->project);

        $milestone->delete();

        return redirect()->route('projects.milestones.index', $milestone->project_id)->with('status', __('Milestone deleted.'));
    }
}
