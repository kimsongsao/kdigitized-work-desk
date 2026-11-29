<?php

namespace App\Http\Controllers;

use App\Enums\Feature;
use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Http\Requests\StoreProjectRequest;
use App\Http\Requests\UpdateProjectRequest;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProjectController extends Controller
{
    /**
     * List the projects the user can see, open ones first.
     */
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Project::class);

        $user = $request->user();
        $filter = in_array($request->query('filter'), ['open', 'closed', 'mine', 'all'], true) ? $request->query('filter') : 'open';
        $search = trim((string) $request->query('q'));

        $visible = Project::visibleTo($user);

        $projects = (clone $visible)
            ->with(['owner', 'members', 'team'])
            ->withTaskCounts()
            ->when($filter === 'open', fn ($query) => $query->open())
            ->when($filter === 'closed', fn ($query) => $query->whereNotIn('status', ProjectStatus::open()))
            ->when($filter === 'mine', fn ($query) => $query->where(fn ($query) => $query
                ->whereBelongsTo($user, 'owner')
                ->orWhereHas('members', fn ($query) => $query->whereKey($user->id))))
            ->when($search !== '', fn ($query) => $query->whereLike('name', "%{$search}%"))
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->latest('id')
            ->paginate(12)
            ->withQueryString();

        return view('projects.index', [
            'projects' => $projects,
            'filter' => $filter,
            'search' => $search,
            'statusCounts' => (clone $visible)->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status'),
            'overdueCount' => (clone $visible)->open()->whereDate('due_date', '<', today())->count(),
        ]);
    }

    /**
     * Show the form for starting a project.
     */
    public function create(Request $request): View
    {
        Gate::authorize('create', Project::class);

        return $this->form(new Project([
            'color' => 'blue',
            'owner_id' => $request->user()->id,
            'start_date' => today(),
        ]));
    }

    /**
     * Store a new project.
     */
    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = $this->save(new Project, $request);

        return redirect()->route('projects.show', $project)->with('status', __('Project created. Add milestones and tasks to plan the work.'));
    }

    /**
     * Show the project overview: progress, milestones, people and recent work.
     */
    public function show(Project $project): View
    {
        Gate::authorize('view', $project);

        $project->load(['owner', 'members', 'team'])->loadCount([
            'tasks',
            'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
            'tasks as overdue_tasks_count' => fn ($query) => $query->overdue(),
        ]);

        return view('projects.show', [
            'project' => $project,
            'milestones' => $project->milestones()->withCount([
                'tasks',
                'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
            ])->get(),
            'statusCounts' => $project->tasks()->toBase()->selectRaw('status, count(*) as aggregate')->groupBy('status')->pluck('aggregate', 'status'),
            'hours' => $project->tasks()->toBase()->selectRaw('coalesce(sum(planned_hours), 0) as planned, coalesce(sum(remaining_hours), 0) as remaining')->first(),
            'recentTasks' => $project->tasks()->with(['assignee', 'milestone'])->latest('updated_at')->limit(6)->get(),
            'upcomingTasks' => $project->tasks()->open()->whereNotNull('due_date')->with(['assignee'])->orderBy('due_date')->limit(6)->get(),
        ]);
    }

    /**
     * Show the form for editing the project.
     */
    public function edit(Project $project): View
    {
        Gate::authorize('update', $project);

        return $this->form($project->load('members'));
    }

    /**
     * Update the project's details and members.
     */
    public function update(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $this->save($project, $request);

        return redirect()->route('projects.show', $project)->with('status', __('Project updated.'));
    }

    /**
     * Delete the project with its milestones and tasks.
     */
    public function destroy(Project $project): RedirectResponse
    {
        Gate::authorize('delete', $project);

        $project->delete();

        return redirect()->route('projects.index')->with('status', __('Project deleted.'));
    }

    /**
     * Save the project's details and members together. The owner is always a member.
     */
    private function save(Project $project, StoreProjectRequest $request): Project
    {
        DB::transaction(function () use ($project, $request): void {
            $project->fill($request->safe()->except('members'))->save();
            $project->members()->sync(collect($request->validated('members', []))->push($project->owner_id)->unique()->all());
        });

        return $project;
    }

    /**
     * Render the create/edit form.
     */
    private function form(Project $project): View
    {
        return view('projects.form', [
            'project' => $project,
            'people' => User::projectEligible()->with('teams')->orderBy('name')->get(),
            'teams' => auth()->user()->organization->hasFeature(Feature::Teams) ? Team::orderBy('name')->get() : collect(),
        ]);
    }
}
