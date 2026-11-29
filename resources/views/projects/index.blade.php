@php
    use App\Enums\ProjectStatus;

    $filters = [
        'open' => __('Open'),
        'mine' => __('My projects'),
        'closed' => __('Closed'),
        'all' => __('All'),
    ];
@endphp

<x-layouts.app :title="__('Projects')">
    <x-slot:header>
        <x-page-header :pretitle="__('Work')" :title="__('Projects')">
            <div class="text-secondary mt-1">{{ __('Plan IT projects, split them into milestones and tasks, and follow them through to delivery.') }}</div>
            <x-slot:actions>
                @can('create', App\Models\Project::class)
                    <a href="{{ route('projects.import.create') }}" class="btn btn-outline-primary"><i class="ti ti-file-spreadsheet icon"></i> {{ __('Import from Excel') }}</a>
                    <a href="{{ route('projects.create') }}" class="btn btn-primary"><i class="ti ti-plus icon"></i> {{ __('New project') }}</a>
                @endcan
            </x-slot:actions>
        </x-page-header>
    </x-slot:header>

    <div class="row row-deck row-cards mb-3">
        @foreach ([
            [ProjectStatus::Planning, 'ti-pencil'],
            [ProjectStatus::Active, 'ti-player-play'],
            [ProjectStatus::OnHold, 'ti-player-pause'],
            [ProjectStatus::Completed, 'ti-circle-check'],
        ] as [$status, $icon])
            <div class="col-6 col-lg">
                <div class="card card-sm">
                    <div class="card-body">
                        <div class="row align-items-center">
                            <div class="col-auto"><span class="avatar bg-{{ $status->color() }}-lt"><i class="ti {{ $icon }}"></i></span></div>
                            <div class="col">
                                <div class="h3 mb-0">{{ $statusCounts[$status->value] ?? 0 }}</div>
                                <div class="text-secondary">{{ $status->label() }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
        <div class="col-12 col-lg">
            <div class="card card-sm">
                <div class="card-body">
                    <div class="row align-items-center">
                        <div class="col-auto"><span @class(['avatar', 'bg-red text-white' => $overdueCount > 0, 'bg-secondary-lt' => $overdueCount === 0])><i class="ti ti-alarm"></i></span></div>
                        <div class="col">
                            <div class="h3 mb-0">{{ $overdueCount }}</div>
                            <div class="text-secondary">{{ __('Overdue') }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <div class="btn-group" role="group" aria-label="{{ __('Filter projects') }}">
            @foreach ($filters as $key => $label)
                <a href="{{ route('projects.index', array_filter(['filter' => $key, 'q' => $search])) }}" @class(['btn', 'btn-primary' => $filter === $key]) @if ($filter === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('projects.index') }}" class="ms-md-auto flex-fill flex-md-grow-0" style="min-width: 16rem">
            <input type="hidden" name="filter" value="{{ $filter }}">
            <div class="input-icon">
                <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                <input type="search" name="q" value="{{ $search }}" class="form-control" placeholder="{{ __('Search projects…') }}" aria-label="{{ __('Search projects…') }}">
            </div>
        </form>
    </div>

    <div class="row row-cards">
        @forelse ($projects as $project)
            @php($progress = $project->progress())
            <div class="col-md-6 col-xl-4">
                <div class="card card-link card-link-pop h-100">
                    <div class="card-status-top bg-{{ $project->color }}"></div>
                    <div class="card-body d-flex flex-column">
                        <div class="d-flex align-items-start gap-2 mb-2">
                            <a href="{{ route('projects.show', $project) }}" class="stretched-link text-reset flex-fill">
                                <h3 class="card-title mb-0">{{ $project->name }}</h3>
                            </a>
                            <x-badge :value="$project->status" class="flex-shrink-0" />
                        </div>
                        @if ($project->description)
                            <p class="text-secondary small mb-3 project-card-description">{{ $project->description }}</p>
                        @endif

                        <div class="mt-auto">
                            <div class="d-flex justify-content-between small mb-1">
                                <span class="text-secondary">{{ __(':done of :total tasks done', ['done' => $project->done_tasks_count, 'total' => $project->tasks_count]) }}</span>
                                <strong>{{ $progress }}%</strong>
                            </div>
                            <div class="progress progress-sm mb-3" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Progress') }}">
                                <div class="progress-bar bg-{{ $project->status === ProjectStatus::Completed ? 'green' : $project->color }}" style="width: {{ $progress }}%"></div>
                            </div>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <div class="avatar-list avatar-list-stacked">
                                    @foreach ($project->members->take(5) as $member)
                                        <x-avatar :user="$member" size="xs" />
                                    @endforeach
                                    @if ($project->members->count() > 5)
                                        <span class="avatar avatar-xs">+{{ $project->members->count() - 5 }}</span>
                                    @endif
                                </div>
                                <div class="ms-auto d-flex flex-wrap gap-1">
                                    @if ($project->overdue_tasks_count > 0)
                                        <span class="badge bg-red-lt" title="{{ __('Overdue tasks') }}"><i class="ti ti-alarm"></i> {{ $project->overdue_tasks_count }}</span>
                                    @endif
                                    <x-due-date :date="$project->due_date" :overdue="$project->isOverdue()" :done="! $project->status->isOpen()" />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card">
                    @if ($search !== '' || $filter !== 'open')
                        <x-empty-state icon="ti-search" :title="__('No projects found')" :subtitle="__('Try another filter or search term.')" />
                    @else
                        <x-empty-state icon="ti-briefcase" :title="__('No projects yet')" :subtitle="__('Start a project for rollouts, migrations or upgrades and track every task until it is delivered.')">
                            @can('create', App\Models\Project::class)
                                <x-slot:action>
                                    <a href="{{ route('projects.create') }}" class="btn btn-primary"><i class="ti ti-plus icon"></i> {{ __('New project') }}</a>
                                </x-slot:action>
                            @endcan
                        </x-empty-state>
                    @endif
                </div>
            </div>
        @endforelse
    </div>

    @if ($projects->hasPages())
        <div class="mt-3">{{ $projects->links() }}</div>
    @endif
</x-layouts.app>
