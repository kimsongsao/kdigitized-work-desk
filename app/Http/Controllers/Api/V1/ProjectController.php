<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ProjectStatus;
use App\Enums\TaskStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProjectController extends Controller
{
    /**
     * List the projects visible to the current user.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Project::class);

        $filters = $request->validate([
            'filter' => ['nullable', Rule::in(['open', 'closed', 'mine', 'all'])],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $filter = $filters['filter'] ?? 'open';
        $user = $request->user();

        $projects = Project::visibleTo($user)
            ->with(['owner.role', 'team'])
            ->withTaskCounts()
            ->when($filter === 'open', fn ($query) => $query->open())
            ->when($filter === 'closed', fn ($query) => $query->whereNotIn('status', ProjectStatus::open()))
            ->when($filter === 'mine', fn ($query) => $query->where(fn ($query) => $query
                ->whereBelongsTo($user, 'owner')
                ->orWhereHas('members', fn ($query) => $query->whereKey($user->id))))
            ->when($filters['search'] ?? null, fn ($query, string $search) => $query->whereLike('name', "%{$search}%"))
            ->orderByRaw('due_date is null')
            ->orderBy('due_date')
            ->latest('id')
            ->paginate($request->integer('per_page', 20))
            ->withQueryString();

        return ProjectResource::collection($projects);
    }

    /**
     * Show a project with its members and milestones.
     */
    public function show(Project $project): ProjectResource
    {
        Gate::authorize('view', $project);

        $project->load([
            'owner.role',
            'members.role',
            'team',
            'milestones' => fn ($query) => $query->withCount([
                'tasks',
                'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
            ]),
        ])->loadCount([
            'tasks',
            'tasks as done_tasks_count' => fn ($query) => $query->where('status', TaskStatus::Done),
            'tasks as overdue_tasks_count' => fn ($query) => $query->overdue(),
        ]);

        return ProjectResource::make($project);
    }
}
