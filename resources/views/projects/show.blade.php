@php
    use App\Enums\ProjectStatus;
    use App\Enums\TaskStatus;

    $progress = $project->progress();
    $openTasks = $project->tasks_count - $project->done_tasks_count;
    $daysLeft = $project->due_date ? (int) today()->diffInDays($project->due_date, false) : null;
    $steps = [
        [ProjectStatus::Planning, __('Plan')],
        [ProjectStatus::Active, __('Execute')],
        [ProjectStatus::Completed, __('Deliver')],
    ];
    $stage = match ($project->status) {
        ProjectStatus::Planning, ProjectStatus::Cancelled => 0,
        ProjectStatus::Active, ProjectStatus::OnHold => 1,
        ProjectStatus::Completed => 2,
    };
@endphp

<x-layouts.app :title="$project->name">
    <x-slot:header>
        <x-project-header :project="$project" active="overview" />
    </x-slot:header>

    <div class="card mb-3">
        <div class="card-body py-3">
            <div class="steps steps-counter steps-{{ $project->status === ProjectStatus::Cancelled ? 'secondary' : 'green' }} my-2">
                @foreach ($steps as $index => [$status, $label])
                    <span @class(['step-item', 'active' => $index === $stage])>
                        {{ $label }}
                        @if ($index === $stage && in_array($project->status, [ProjectStatus::OnHold, ProjectStatus::Cancelled], true))
                            <span class="badge bg-{{ $project->status->color() }}-lt ms-1">{{ $project->status->label() }}</span>
                        @endif
                    </span>
                @endforeach
            </div>
        </div>
    </div>

    <div class="row row-deck row-cards">
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">{{ __('Progress') }}</div>
                    <div class="h1 mb-2">{{ $progress }}%</div>
                    <div class="progress progress-sm" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Progress') }}">
                        <div class="progress-bar bg-{{ $project->color }}" style="width: {{ $progress }}%"></div>
                    </div>
                    <div class="text-secondary small mt-2">{{ __(':done of :total tasks done', ['done' => $project->done_tasks_count, 'total' => $project->tasks_count]) }}</div>
                    @if ((float) $hours->planned > 0)
                        <div class="text-secondary small"><i class="ti ti-hourglass"></i> {{ __(':remaining h left of :planned h', ['remaining' => (float) $hours->remaining + 0, 'planned' => (float) $hours->planned + 0]) }}</div>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <a href="{{ route('projects.tasks.index', $project) }}" class="card card-link">
                <div class="card-body">
                    <div class="subheader">{{ __('Open tasks') }}</div>
                    <div class="h1 mb-2">{{ $openTasks }}</div>
                    <div class="d-flex flex-wrap gap-1">
                        @foreach (TaskStatus::cases() as $status)
                            @continue($status === TaskStatus::Done)
                            <span class="badge bg-{{ $status->color() }}-lt">{{ $status->label() }} {{ $statusCounts[$status->value] ?? 0 }}</span>
                        @endforeach
                    </div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-3">
            <a href="{{ route('projects.tasks.index', [$project, 'overdue' => 1]) }}" class="card card-link">
                <div class="card-body">
                    <div class="subheader">{{ __('Overdue tasks') }}</div>
                    <div @class(['h1 mb-2', 'text-red' => $project->overdue_tasks_count > 0])>{{ $project->overdue_tasks_count }}</div>
                    <div class="text-secondary small">{{ $project->overdue_tasks_count > 0 ? __('Past their due date and not done') : __('Everything is on schedule') }}</div>
                </div>
            </a>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="subheader">{{ __('Schedule') }}</div>
                    @if ($project->status === ProjectStatus::Completed)
                        <div class="h1 mb-2 text-green"><i class="ti ti-flag-check"></i></div>
                        <div class="text-secondary small">{{ __('Delivered :date', ['date' => $project->completed_at->forViewer()->translatedFormat('j M Y')]) }}</div>
                    @elseif ($daysLeft === null)
                        <div class="h1 mb-2 text-secondary">—</div>
                        <div class="text-secondary small">{{ __('No due date set') }}</div>
                    @elseif ($daysLeft < 0)
                        <div class="h1 mb-2 text-red">{{ trans_choice('{1} 1 day late|[2,*] :count days late', abs($daysLeft), ['count' => abs($daysLeft)]) }}</div>
                        <div class="text-secondary small">{{ __('Was due :date', ['date' => $project->due_date->translatedFormat('j M Y')]) }}</div>
                    @else
                        <div class="h1 mb-2">{{ trans_choice('{0} Due today|{1} 1 day left|[2,*] :count days left', $daysLeft, ['count' => $daysLeft]) }}</div>
                        <div class="text-secondary small">{{ __('Due :date', ['date' => $project->due_date->translatedFormat('j M Y')]) }}</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row row-cards mt-0">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header">
                    <div>
                        <h3 class="card-title">{{ __('Milestones') }}</h3>
                        <div class="card-subtitle">{{ __('The checkpoints on the way to delivery') }}</div>
                    </div>
                    <div class="card-actions"><a href="{{ route('projects.milestones.index', $project) }}" class="btn btn-sm">{{ __('View roadmap') }}</a></div>
                </div>
                <div class="list-group list-group-flush">
                    @forelse ($milestones as $milestone)
                        @php($milestoneProgress = $milestone->progress())
                        <div class="list-group-item">
                            <div class="row align-items-center g-3">
                                <div class="col-auto">
                                    <span @class(['avatar avatar-sm', 'bg-green text-white' => $milestone->isCompleted(), 'bg-red-lt' => $milestone->isOverdue(), 'bg-secondary-lt' => ! $milestone->isCompleted() && ! $milestone->isOverdue()])>
                                        <i class="ti {{ $milestone->isCompleted() ? 'ti-check' : 'ti-flag' }}"></i>
                                    </span>
                                </div>
                                <div class="col">
                                    <div class="d-flex flex-wrap align-items-center gap-2">
                                        <a href="{{ route('projects.tasks.index', [$project, 'milestone' => $milestone->id]) }}" class="fw-medium text-reset">{{ $milestone->name }}</a>
                                        <x-due-date :date="$milestone->due_date" :overdue="$milestone->isOverdue()" :done="$milestone->isCompleted()" />
                                    </div>
                                    <div class="progress progress-sm mt-2" role="progressbar" aria-valuenow="{{ $milestoneProgress }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $milestone->name }}">
                                        <div class="progress-bar bg-{{ $milestone->isCompleted() ? 'green' : $project->color }}" style="width: {{ $milestoneProgress }}%"></div>
                                    </div>
                                </div>
                                <div class="col-auto text-secondary small text-end" style="min-width: 5rem">{{ $milestone->done_tasks_count }}/{{ $milestone->tasks_count }} · {{ $milestoneProgress }}%</div>
                            </div>
                        </div>
                    @empty
                        <x-empty-state icon="ti-flag" :title="__('No milestones yet')" :subtitle="__('Break the project into phases such as Design, Rollout and Handover.')" class="py-4">
                            @can('update', $project)
                                <x-slot:action>
                                    <a href="{{ route('projects.milestones.index', $project) }}" class="btn btn-primary"><i class="ti ti-plus icon"></i> {{ __('Add milestone') }}</a>
                                </x-slot:action>
                            @endcan
                        </x-empty-state>
                    @endforelse
                </div>
            </div>

            <div class="row row-cards mt-0">
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><h3 class="card-title">{{ __('Coming up') }}</h3></div>
                        <div class="list-group list-group-flush list-group-hoverable">
                            @forelse ($upcomingTasks as $task)
                                <a href="{{ route('tasks.show', $task) }}" class="list-group-item list-group-item-action">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="flex-fill text-truncate">{{ $task->title }}</span>
                                        <x-due-date :date="$task->due_date" :overdue="$task->isOverdue()" />
                                        @if ($task->assignee)<x-avatar :user="$task->assignee" size="xs" />@endif
                                    </div>
                                </a>
                            @empty
                                <div class="list-group-item text-secondary">{{ __('No open tasks with a due date.') }}</div>
                            @endforelse
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="card h-100">
                        <div class="card-header"><h3 class="card-title">{{ __('Recently updated') }}</h3></div>
                        <div class="list-group list-group-flush list-group-hoverable">
                            @forelse ($recentTasks as $task)
                                <a href="{{ route('tasks.show', $task) }}" class="list-group-item list-group-item-action">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="status-dot bg-{{ $task->status->color() }} flex-shrink-0" title="{{ $task->status->label() }}"></span>
                                        <span class="flex-fill text-truncate">{{ $task->title }}</span>
                                        <span class="text-secondary small flex-shrink-0">{{ $task->updated_at->diffForHumans(short: true) }}</span>
                                    </div>
                                </a>
                            @empty
                                <div class="list-group-item">
                                    <span class="text-secondary">{{ __('No tasks yet.') }}</span>
                                    @can('work', $project)
                                        <a href="{{ route('projects.tasks.create', $project) }}">{{ __('Add the first task') }}</a>
                                    @endcan
                                </div>
                            @endforelse
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h3 class="card-title">{{ __('Details') }}</h3></div>
                <div class="card-body">
                    @if ($project->description)
                        <div class="ticket-body mb-3">{{ $project->description }}</div>
                    @endif
                    <div class="datagrid">
                        <div class="datagrid-item">
                            <div class="datagrid-title">{{ __('Project owner') }}</div>
                            <div class="datagrid-content">
                                @if ($project->owner)
                                    <div class="d-flex align-items-center gap-2"><x-avatar :user="$project->owner" size="xs" /> {{ $project->owner->name }}</div>
                                @else
                                    <span class="text-secondary fst-italic">{{ __('Nobody') }}</span>
                                @endif
                            </div>
                        </div>
                        @if ($project->team)
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Team') }}</div>
                                <div class="datagrid-content"><span class="badge bg-{{ $project->team->color }}-lt"><i class="ti ti-users-group"></i> {{ $project->team->name }}</span></div>
                            </div>
                        @endif
                        <div class="datagrid-item">
                            <div class="datagrid-title">{{ __('Start date') }}</div>
                            <div class="datagrid-content">{{ $project->start_date?->translatedFormat('j M Y') ?? '—' }}</div>
                        </div>
                        <div class="datagrid-item">
                            <div class="datagrid-title">{{ __('Due date') }}</div>
                            <div @class(['datagrid-content', 'text-red' => $project->isOverdue()])>{{ $project->due_date?->translatedFormat('j M Y') ?? '—' }}</div>
                        </div>
                        @if ($project->completed_at)
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Completed') }}</div>
                                <div class="datagrid-content">{{ $project->completed_at->forViewer()->translatedFormat('j M Y') }}</div>
                            </div>
                        @endif
                        <div class="datagrid-item">
                            <div class="datagrid-title">{{ __('Created') }}</div>
                            <div class="datagrid-content">{{ $project->created_at->forViewer()->translatedFormat('j M Y') }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card mt-3">
                <div class="card-header">
                    <h3 class="card-title">{{ __('Members') }} <span class="badge bg-secondary-lt ms-1">{{ $project->members->count() }}</span></h3>
                    @can('update', $project)
                        <div class="card-actions"><a href="{{ route('projects.edit', $project) }}" class="btn btn-sm">{{ __('Manage') }}</a></div>
                    @endcan
                </div>
                <div class="list-group list-group-flush">
                    @foreach ($project->members->sortBy('name') as $member)
                        <a href="{{ route('projects.board', [$project, 'assignee' => $member->id]) }}" class="list-group-item list-group-item-action d-flex align-items-center gap-2">
                            <x-avatar :user="$member" size="sm" />
                            <div class="flex-fill">
                                <div>{{ $member->name }}</div>
                                <div class="text-secondary small">{{ $member->is($project->owner) ? __('Project owner') : __($member->role->name) }}</div>
                            </div>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
