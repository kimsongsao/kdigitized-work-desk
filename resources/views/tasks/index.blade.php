@php
    use App\Enums\TaskStatus;
@endphp

<x-layouts.app :title="__('Tasks').' · '.$project->name">
    <x-slot:header>
        <x-project-header :project="$project" active="tasks" />
    </x-slot:header>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('projects.tasks.index', $project) }}" class="row g-2 w-100 align-items-center" data-auto-submit>
                <div class="col-12 col-md">
                    <div class="input-icon">
                        <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="{{ __('Search tasks…') }}" aria-label="{{ __('Search tasks…') }}">
                    </div>
                </div>
                <div class="col-6 col-md-auto">
                    <select name="status" class="form-select" aria-label="{{ __('Status') }}">
                        <option value="">{{ __('Any status') }}</option>
                        @foreach (TaskStatus::cases() as $status)
                            <option value="{{ $status->value }}" @selected(($filters['status'] ?? null) === $status->value)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-auto">
                    <select name="assignee" class="form-select" aria-label="{{ __('Assignee') }}">
                        <option value="">{{ __('Everyone') }}</option>
                        <option value="me" @selected(($filters['assignee'] ?? null) === 'me')>{{ __('Assigned to me') }}</option>
                        <option value="unassigned" @selected(($filters['assignee'] ?? null) === 'unassigned')>{{ __('Unassigned') }}</option>
                        @foreach ($people as $person)
                            <option value="{{ $person->id }}" @selected(($filters['assignee'] ?? null) === (string) $person->id)>{{ $person->name }}</option>
                        @endforeach
                    </select>
                </div>
                @if ($milestones->isNotEmpty())
                    <div class="col-6 col-md-auto">
                        <select name="milestone" class="form-select" aria-label="{{ __('Milestone') }}">
                            <option value="">{{ __('All milestones') }}</option>
                            <option value="none" @selected(($filters['milestone'] ?? null) === 'none')>{{ __('No milestone') }}</option>
                            @foreach ($milestones as $milestone)
                                <option value="{{ $milestone->id }}" @selected(($filters['milestone'] ?? null) === (string) $milestone->id)>{{ $milestone->name }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-6 col-md-auto">
                    <label class="form-check form-switch mb-0">
                        <input type="checkbox" name="overdue" value="1" class="form-check-input" @checked(! empty($filters['overdue']))>
                        <span class="form-check-label">{{ __('Overdue only') }}</span>
                    </label>
                </div>
                <noscript><div class="col-auto"><button type="submit" class="btn">{{ __('Filter') }}</button></div></noscript>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-vcenter card-table table-hover">
                <thead>
                    <tr>
                        <th>{{ __('Task') }}</th>
                        <th>{{ __('Status') }}</th>
                        <th>{{ __('Priority') }}</th>
                        <th>{{ __('Assignee') }}</th>
                        <th class="text-end text-nowrap">{{ __('Hours') }}</th>
                        <th>{{ __('Due date') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tasks as $task)
                        <tr data-href="{{ route('tasks.show', $task) }}" @class(['text-secondary' => $task->status === TaskStatus::Done])>
                            <td>
                                <a href="{{ route('tasks.show', $task) }}" @class(['text-reset fw-medium', 'text-decoration-line-through' => $task->status === TaskStatus::Done])>{{ $task->title }}</a>
                                <div class="d-flex flex-wrap gap-2 small text-secondary mt-1">
                                    @if ($task->milestone)<span><i class="ti ti-flag"></i> {{ $task->milestone->name }}</span>@endif
                                    @if ($task->comments_count)<span><i class="ti ti-message"></i> {{ $task->comments_count }}</span>@endif
                                    @if ($task->ticket_id)<span><i class="ti ti-ticket"></i> {{ __('Linked ticket') }}</span>@endif
                                </div>
                            </td>
                            <td><x-badge :value="$task->status" /></td>
                            <td><x-badge :value="$task->priority" /></td>
                            <td>
                                @if ($task->assignee)
                                    <div class="d-flex align-items-center gap-2"><x-avatar :user="$task->assignee" size="xs" /> <span class="text-nowrap">{{ $task->assignee->name }}</span></div>
                                @else
                                    <span class="text-secondary fst-italic">{{ __('Unassigned') }}</span>
                                @endif
                            </td>
                            <td class="text-end text-nowrap text-secondary" title="{{ __('Remaining hours') }} / {{ __('Planned hours') }}">{{ $task->planned_hours !== null ? (($task->remaining_hours ?? 0) + 0).' / '.($task->planned_hours + 0).__('h') : '—' }}</td>
                            <td><x-due-date :date="$task->due_date" :overdue="$task->isOverdue()" :done="$task->status === TaskStatus::Done" /></td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6">
                                <x-empty-state icon="ti-list-check" :title="array_filter($filters) ? __('No tasks match these filters') : __('No tasks yet')" :subtitle="array_filter($filters) ? null : __('Break the work into small tasks that one person can finish.')">
                                    @can('work', $project)
                                        <x-slot:action>
                                            <a href="{{ route('projects.tasks.create', $project) }}" class="btn btn-primary"><i class="ti ti-plus icon"></i> {{ __('New task') }}</a>
                                        </x-slot:action>
                                    @endcan
                                </x-empty-state>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($tasks->hasPages())
            <div class="card-footer">{{ $tasks->links() }}</div>
        @endif
    </div>
</x-layouts.app>
