@php
    use App\Enums\TaskStatus;
    use App\Enums\TicketPriority;

    $user = auth()->user();
    $canWork = $user->can('work', $project);
    $quickActions = $canWork ? collect([
        $task->assignee_id !== $user->id && $people->contains('id', $user->id) ? ['assignee_id', $user->id, __('Assign to me'), 'ti-user-check', 'btn-outline-primary'] : null,
        $task->status === TaskStatus::Todo ? ['status', TaskStatus::InProgress->value, __('Start working'), 'ti-player-play', 'btn-outline-primary'] : null,
        $task->status === TaskStatus::InProgress ? ['status', TaskStatus::InReview->value, __('Send for review'), 'ti-eye-check', 'btn-outline-primary'] : null,
        $task->status !== TaskStatus::Done ? ['status', TaskStatus::Done->value, __('Mark done'), 'ti-circle-check', 'btn-success'] : null,
        $task->status === TaskStatus::Done ? ['status', TaskStatus::Todo->value, __('Reopen'), 'ti-refresh', 'btn-outline-secondary'] : null,
    ])->filter() : collect();
@endphp

<x-layouts.app :title="$task->title">
    <x-slot:header>
        <div class="page-header d-print-none">
            <div class="container-xl">
                <div class="row g-2 align-items-center">
                    <div class="col">
                        <div class="page-pretitle">
                            <a href="{{ route('projects.board', $project) }}" class="text-reset"><span class="badge bg-{{ $project->color }} me-1"></span>{{ $project->name }}</a>
                        </div>
                        <h2 class="page-title">{{ $task->title }}</h2>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            <x-badge :value="$task->status" />
                            <x-badge :value="$task->priority" />
                            @if ($task->story_points !== null)
                                <span class="badge bg-secondary-lt" title="{{ __('Story points') }}"><i class="ti ti-chart-dots-3"></i> {{ trans_choice('{1} 1 point|[0,*] :count points', $task->story_points, ['count' => $task->story_points]) }}</span>
                            @endif
                            @if ($task->planned_hours !== null || $task->remaining_hours !== null)
                                <span class="badge bg-secondary-lt" title="{{ __('Remaining hours') }} / {{ __('Planned hours') }}"><i class="ti ti-hourglass"></i> {{ __(':remaining h left of :planned h', ['remaining' => ($task->remaining_hours ?? 0) + 0, 'planned' => ($task->planned_hours ?? 0) + 0]) }}</span>
                            @endif
                            <x-due-date :date="$task->due_date" :overdue="$task->isOverdue()" :done="$task->status === TaskStatus::Done" />
                        </div>
                    </div>
                    <div class="col-12 col-md-auto ms-auto">
                        <div class="btn-list">
                            @foreach ($quickActions as [$field, $value, $label, $icon, $style])
                                <form method="POST" action="{{ route('tasks.update', $task) }}">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                                    <button type="submit" class="btn {{ $style }}"><i class="ti {{ $icon }} icon"></i> {{ $label }}</button>
                                </form>
                            @endforeach
                            @if ($canWork)
                                <div class="dropdown">
                                    <button type="button" class="btn btn-icon" data-bs-toggle="dropdown" aria-label="{{ __('More actions') }}"><i class="ti ti-dots-vertical"></i></button>
                                    <div class="dropdown-menu dropdown-menu-end">
                                        <a href="{{ route('tasks.edit', $task) }}" class="dropdown-item"><i class="ti ti-pencil icon dropdown-item-icon"></i> {{ __('Edit task') }}</a>
                                        @can('deleteTask', [$project, $task])
                                            <form method="POST" action="{{ route('tasks.destroy', $task) }}" data-confirm="{{ __('Delete this task and its comments?') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="dropdown-item text-danger"><i class="ti ti-trash icon dropdown-item-icon"></i> {{ __('Delete task') }}</button>
                                            </form>
                                        @endcan
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </x-slot:header>

    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-body">
                    @if (filled($task->description))
                        <div class="ticket-body">{{ $task->description }}</div>
                    @else
                        <div class="text-secondary fst-italic">{{ __('No description.') }}</div>
                    @endif
                </div>
            </div>

            <div class="card mt-3" id="comments">
                <div class="card-header">
                    <h3 class="card-title"><i class="ti ti-messages icon me-1"></i> {{ __('Discussion') }} <span class="badge bg-secondary-lt ms-2">{{ $task->comments->count() }}</span></h3>
                </div>
                <div class="card-body">
                    @forelse ($task->comments as $comment)
                        <div @class(['d-flex gap-3 mb-3', 'flex-row-reverse' => $comment->author?->is($user)])>
                            <x-avatar :user="$comment->author" class="flex-shrink-0" />
                            <div @class(['reply-bubble p-3 flex-fill', 'bg-primary-lt' => $comment->author?->is($user), 'bg-body-tertiary border' => ! $comment->author?->is($user)]) style="max-width: 85%">
                                <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                    <strong>{{ $comment->author?->name ?? __('Deleted user') }}</strong>
                                    <span class="text-secondary small ms-auto" title="{{ $comment->created_at->forViewer()->translatedFormat('j M Y, H:i') }}">{{ $comment->created_at->diffForHumans() }}</span>
                                </div>
                                <div class="ticket-body">{{ $comment->body }}</div>
                            </div>
                        </div>
                    @empty
                        <x-empty-state icon="ti-message-circle" :title="__('No comments yet')" :subtitle="__('Share progress, blockers or questions with the project team.')" class="py-3" />
                    @endforelse
                </div>
                @if ($canWork)
                    <form method="POST" action="{{ route('tasks.comments.store', $task) }}" class="card-footer">
                        @csrf
                        <label class="form-label" for="body">{{ __('Add a comment') }}</label>
                        <textarea id="body" name="body" rows="3" required maxlength="10000" @class(['form-control', 'is-invalid' => $errors->has('body')]) placeholder="{{ __('Write an update…') }}">{{ old('body') }}</textarea>
                        <x-field-error name="body" />
                        <div class="d-flex mt-3">
                            <button type="submit" class="btn btn-primary ms-auto"><i class="ti ti-send icon"></i> {{ __('Comment') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>

        <div class="col-lg-4">
            @if ($canWork)
                <form method="POST" action="{{ route('tasks.update', $task) }}" class="card" data-auto-submit>
                    @csrf
                    @method('PATCH')
                    <div class="card-header">
                        <h3 class="card-title">{{ __('Details') }}</h3>
                        <div class="card-actions text-secondary small"><i class="ti ti-device-floppy"></i> {{ __('Changes save automatically') }}</div>
                    </div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="status">{{ __('Status') }}</label>
                            <select id="status" name="status" class="form-select">
                                @foreach (TaskStatus::cases() as $status)
                                    <option value="{{ $status->value }}" @selected($task->status === $status)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="priority">{{ __('Priority') }}</label>
                            <select id="priority" name="priority" class="form-select">
                                @foreach (TicketPriority::cases() as $priority)
                                    <option value="{{ $priority->value }}" @selected($task->priority === $priority)>{{ $priority->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="assignee_id">{{ __('Assignee') }}</label>
                            <select id="assignee_id" name="assignee_id" class="form-select">
                                <option value="">{{ __('Unassigned') }}</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected($task->assignee_id === $person->id)>{{ $person->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="milestone_id">{{ __('Milestone') }}</label>
                            <select id="milestone_id" name="milestone_id" class="form-select">
                                <option value="">{{ __('No milestone') }}</option>
                                @foreach ($milestones as $milestone)
                                    <option value="{{ $milestone->id }}" @selected($task->milestone_id === $milestone->id)>{{ $milestone->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row g-2">
                            <div class="col-7">
                                <label class="form-label" for="due_date">{{ __('Due date') }}</label>
                                <input id="due_date" name="due_date" type="date" value="{{ $task->due_date?->toDateString() }}" class="form-control">
                            </div>
                            <div class="col-5">
                                <label class="form-label" for="story_points">{{ __('Story points') }}</label>
                                <input id="story_points" name="story_points" type="number" min="0" max="100" inputmode="numeric" value="{{ $task->story_points }}" placeholder="—" @class(['form-control', 'is-invalid' => $errors->has('story_points')])>
                                <x-field-error name="story_points" />
                            </div>
                        </div>
                        <div class="row g-2 mt-1">
                            <div class="col-6">
                                <label class="form-label" for="planned_hours">{{ __('Planned hours') }}</label>
                                <input id="planned_hours" name="planned_hours" type="number" min="0" max="9999" step="0.25" inputmode="decimal" value="{{ old('planned_hours', $task->planned_hours) }}" placeholder="—" @class(['form-control', 'is-invalid' => $errors->has('planned_hours')])>
                                <x-field-error name="planned_hours" />
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="remaining_hours">{{ __('Remaining hours') }}</label>
                                <input id="remaining_hours" name="remaining_hours" type="number" min="0" max="9999" step="0.25" inputmode="decimal" value="{{ old('remaining_hours', $task->remaining_hours) }}" placeholder="{{ $task->exists ? '—' : __('Same as planned') }}" @class(['form-control', 'is-invalid' => $errors->has('remaining_hours')])>
                                <x-field-error name="remaining_hours" />
                            </div>
                        </div>
                    </div>
                    <noscript>
                        <div class="card-footer d-flex">
                            <button type="submit" class="btn btn-primary ms-auto">{{ __('Save changes') }}</button>
                        </div>
                    </noscript>
                </form>
            @else
                <div class="card">
                    <div class="card-header"><h3 class="card-title">{{ __('Details') }}</h3></div>
                    <div class="card-body">
                        <div class="datagrid">
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Assignee') }}</div>
                                <div class="datagrid-content">{{ $task->assignee?->name ?? __('Unassigned') }}</div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Milestone') }}</div>
                                <div class="datagrid-content">{{ $task->milestone?->name ?? '—' }}</div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Story points') }}</div>
                                <div class="datagrid-content">{{ $task->story_points ?? '—' }}</div>
                            </div>
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Hours') }}</div>
                                <div class="datagrid-content">{{ $task->planned_hours !== null ? __(':remaining h left of :planned h', ['remaining' => $task->remaining_hours + 0, 'planned' => $task->planned_hours + 0]) : '—' }}</div>
                            </div>
                        </div>
                    </div>
                </div>
            @endif

            <div class="card mt-3">
                <div class="card-body">
                    <div class="datagrid">
                        @if ($task->ticket)
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Related ticket') }}</div>
                                <div class="datagrid-content">
                                    @can('view', $task->ticket)
                                        <a href="{{ route('tickets.show', $task->ticket) }}"><i class="ti ti-ticket"></i> {{ $task->ticket->reference }}</a>
                                        <div class="text-secondary small text-truncate">{{ $task->ticket->subject }}</div>
                                    @else
                                        {{ $task->ticket->reference }}
                                    @endcan
                                </div>
                            </div>
                        @endif
                        <div class="datagrid-item">
                            <div class="datagrid-title">{{ __('Created by') }}</div>
                            <div class="datagrid-content">{{ $task->creator?->name ?? '—' }}</div>
                        </div>
                        <div class="datagrid-item">
                            <div class="datagrid-title">{{ __('Created') }}</div>
                            <div class="datagrid-content">{{ $task->created_at->forViewer()->translatedFormat('j M Y, H:i') }}</div>
                        </div>
                        <div class="datagrid-item">
                            <div class="datagrid-title">{{ __('Last update') }}</div>
                            <div class="datagrid-content">{{ $task->updated_at->diffForHumans() }}</div>
                        </div>
                        @if ($task->started_at)
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Started') }}</div>
                                <div class="datagrid-content">{{ $task->started_at->forViewer()->translatedFormat('j M Y, H:i') }}</div>
                            </div>
                        @endif
                        @if ($task->completed_at)
                            <div class="datagrid-item">
                                <div class="datagrid-title">{{ __('Completed') }}</div>
                                <div class="datagrid-content">{{ $task->completed_at->forViewer()->translatedFormat('j M Y, H:i') }}</div>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-layouts.app>
