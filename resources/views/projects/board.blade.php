@php
    $canWork = auth()->user()->can('work', $project);
    $people = collect([$project->owner, ...$project->members])->filter()->unique('id')->sortBy('name');
@endphp

<x-layouts.app :title="__('Board').' · '.$project->name">
    <x-slot:header>
        <x-project-header :project="$project" active="board" />
    </x-slot:header>

    <form method="GET" action="{{ route('projects.board', $project) }}" class="d-flex flex-wrap align-items-center gap-2 mb-3" data-auto-submit>
        <div class="input-icon task-board-search">
            <span class="input-icon-addon"><i class="ti ti-search"></i></span>
            <input type="search" class="form-control" placeholder="{{ __('Find a task…') }}" aria-label="{{ __('Find a task') }}" data-board-search autocomplete="off">
        </div>
        <select name="assignee" class="form-select w-auto" aria-label="{{ __('Assignee') }}">
            <option value="">{{ __('Everyone') }}</option>
            <option value="me" @selected($filters['assignee'] === 'me')>{{ __('Assigned to me') }}</option>
            <option value="unassigned" @selected($filters['assignee'] === 'unassigned')>{{ __('Unassigned') }}</option>
            @foreach ($people as $person)
                <option value="{{ $person->id }}" @selected($filters['assignee'] === (string) $person->id)>{{ $person->name }}</option>
            @endforeach
        </select>
        @if ($milestones->isNotEmpty())
            <select name="milestone" class="form-select w-auto" aria-label="{{ __('Milestone') }}">
                <option value="">{{ __('All milestones') }}</option>
                <option value="none" @selected($filters['milestone'] === 'none')>{{ __('No milestone') }}</option>
                @foreach ($milestones as $milestone)
                    <option value="{{ $milestone->id }}" @selected($filters['milestone'] === (string) $milestone->id)>{{ $milestone->name }}</option>
                @endforeach
            </select>
        @endif
        <noscript><button type="submit" class="btn">{{ __('Filter') }}</button></noscript>
        @if (array_filter($filters))
            <a href="{{ route('projects.board', $project) }}" class="btn btn-link">{{ __('Clear filters') }}</a>
        @endif
        @if ($canWork)
            <span class="text-secondary small ms-auto d-none d-md-inline"><i class="ti ti-hand-move"></i> {{ __('Drag cards between columns to update their status.') }}</span>
        @endif
    </form>

    <div class="task-board" data-board-root @if ($canWork) data-board data-update-url="{{ route('projects.board.update', $project) }}" data-csrf="{{ csrf_token() }}" data-error="{{ __('The board could not be saved. Reloading…') }}" @endif>
        @foreach ($columns as $value => ['status' => $status, 'tasks' => $tasks])
            <section class="task-board-column" aria-labelledby="column-{{ $value }}">
                <header class="task-board-column-header">
                    <span class="status-dot bg-{{ $status->color() }}"></span>
                    <h3 id="column-{{ $value }}" class="mb-0 fs-4">{{ $status->label() }}</h3>
                    <span class="d-flex gap-2 ms-auto text-secondary small">
                        <span title="{{ __('Remaining hours') }}" data-column-hours @if (! $tasks->sum('remaining_hours')) hidden @endif>{{ $tasks->sum('remaining_hours') + 0 }}{{ __('h') }}</span>
                        <span title="{{ __('Story points') }}" data-column-points @if (! $tasks->sum('story_points')) hidden @endif>{{ $tasks->sum('story_points') }} {{ __('pt') }}</span>
                    </span>
                    <span class="badge bg-secondary-lt" data-column-count>{{ $tasks->count() }}</span>
                </header>

                <div class="task-board-column-body" data-column="{{ $value }}">
                    @foreach ($tasks as $task)
                        <x-task-card :task="$task" :can-work="$canWork" />
                    @endforeach
                    <div class="task-board-empty text-secondary small">{{ __('No tasks') }}</div>
                    <div class="task-board-no-match text-secondary small" hidden>{{ __('No matching tasks') }}</div>
                </div>

                @if ($canWork)
                    <form method="POST" action="{{ route('projects.tasks.store', $project) }}" class="task-board-add">
                        @csrf
                        <input type="hidden" name="status" value="{{ $value }}">
                        <input type="hidden" name="stay" value="1">
                        @if (is_numeric($filters['milestone']))
                            <input type="hidden" name="milestone_id" value="{{ $filters['milestone'] }}">
                        @endif
                        <div class="input-group input-group-flat">
                            <input type="text" name="title" required maxlength="200" class="form-control" placeholder="{{ __('Add a task…') }}" aria-label="{{ __('Add a task to :column', ['column' => $status->label()]) }}">
                            <span class="input-group-text">
                                <button type="submit" class="btn btn-sm btn-icon btn-ghost-primary" aria-label="{{ __('Add task') }}"><i class="ti ti-plus"></i></button>
                            </span>
                        </div>
                    </form>
                @endif
            </section>
        @endforeach
    </div>

    @push('scripts')
        @vite('resources/js/project-board.js')
    @endpush
</x-layouts.app>
