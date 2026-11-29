@props(['task', 'canWork' => false])

@php
    use App\Enums\TaskStatus;
@endphp

<div {{ $attributes->class(['card card-sm task-card', 'task-card-done' => $task->status === TaskStatus::Done]) }} data-task-id="{{ $task->id }}" data-points="{{ $task->story_points ?? 0 }}" data-hours="{{ $task->remaining_hours ?? 0 }}" data-search="{{ Str::lower($task->title.' '.($task->assignee?->name ?? '')) }}" @if ($canWork) draggable="true" @endif>
    <div class="card-status-start bg-{{ $task->priority->color() }}"></div>
    <div class="card-body">
        <div class="d-flex align-items-start gap-2">
            <a href="{{ route('tasks.show', $task) }}" class="task-card-title text-reset flex-fill">{{ $task->title }}</a>
            @if ($canWork)
                <div class="dropdown">
                    <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary task-card-menu" data-bs-toggle="dropdown" aria-label="{{ __('Move task') }}"><i class="ti ti-dots"></i></button>
                    <div class="dropdown-menu dropdown-menu-end">
                        <span class="dropdown-header">{{ __('Move to') }}</span>
                        @foreach (TaskStatus::cases() as $status)
                            @continue($status === $task->status)
                            <form method="POST" action="{{ route('tasks.update', $task) }}">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="status" value="{{ $status->value }}">
                                <input type="hidden" name="redirect_to" value="board">
                                <button type="submit" class="dropdown-item"><i class="ti {{ $status->icon() }} icon dropdown-item-icon text-{{ $status->color() }}"></i> {{ $status->label() }}</button>
                            </form>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1 mt-2">
            <x-badge :value="$task->priority" />
            @if ($task->story_points !== null)
                <span class="badge bg-secondary-lt" title="{{ __('Story points') }}">{{ $task->story_points }} {{ __('pt') }}</span>
            @endif
            @if ($task->planned_hours !== null)
                <span class="badge bg-secondary-lt" title="{{ __('Remaining hours') }} / {{ __('Planned hours') }}"><i class="ti ti-hourglass"></i> {{ ($task->remaining_hours ?? 0) + 0 }}/{{ $task->planned_hours + 0 }}{{ __('h') }}</span>
            @endif
            <x-due-date :date="$task->due_date" :overdue="$task->isOverdue()" :done="$task->status === TaskStatus::Done" />
            @if ($task->milestone)
                <span class="badge bg-secondary-lt text-truncate" style="max-width: 9rem"><i class="ti ti-flag"></i> {{ $task->milestone->name }}</span>
            @endif
            @if ($task->ticket_id)
                <span class="badge bg-azure-lt" title="{{ __('Linked ticket') }}"><i class="ti ti-ticket"></i></span>
            @endif
            <span class="ms-auto d-flex align-items-center gap-2">
                @if ($task->comments_count)
                    <span class="text-secondary small"><i class="ti ti-message"></i> {{ $task->comments_count }}</span>
                @endif
                @if ($task->assignee)
                    <x-avatar :user="$task->assignee" size="xs" />
                @else
                    <span class="avatar avatar-xs" title="{{ __('Unassigned') }}"><i class="ti ti-user-question"></i></span>
                @endif
            </span>
        </div>
    </div>
</div>
