@php
    use App\Enums\TaskStatus;

    $canUpdate = auth()->user()->can('update', $project);
@endphp

<x-layouts.app :title="__('Milestones').' · '.$project->name">
    <x-slot:header>
        <x-project-header :project="$project" active="milestones" />
    </x-slot:header>

    <div class="row row-cards">
        <div @class(['col-lg-8' => $canUpdate, 'col-12' => ! $canUpdate])>
            @if ($milestones->isEmpty())
                <div class="card">
                    <x-empty-state icon="ti-flag" :title="__('No milestones yet')" :subtitle="__('Milestones split a project into phases with their own deadline, so you can see early when it is slipping.')" />
                </div>
            @else
                <ul class="timeline">
                    @foreach ($milestones as $milestone)
                        @php($progress = $milestone->progress())
                        <li class="timeline-event">
                            <div @class(['timeline-event-icon', 'bg-green text-white' => $milestone->isCompleted(), 'bg-red-lt' => $milestone->isOverdue(), 'bg-secondary-lt' => ! $milestone->isCompleted() && ! $milestone->isOverdue()])>
                                <i class="ti {{ $milestone->isCompleted() ? 'ti-check' : 'ti-flag' }}"></i>
                            </div>
                            <div class="card timeline-event-card">
                                <div class="card-body">
                                    <div class="d-flex flex-wrap align-items-start gap-2">
                                        <div class="flex-fill">
                                            <h3 class="mb-1">{{ $milestone->name }}</h3>
                                            @if ($milestone->description)
                                                <div class="text-secondary small">{{ $milestone->description }}</div>
                                            @endif
                                        </div>
                                        <x-due-date :date="$milestone->due_date" :overdue="$milestone->isOverdue()" :done="$milestone->isCompleted()" />
                                        @if ($milestone->isCompleted())
                                            <span class="badge bg-green-lt"><i class="ti ti-check"></i> {{ __('Reached :date', ['date' => $milestone->completed_at->forViewer()->translatedFormat('j M')]) }}</span>
                                        @endif
                                        @if ($canUpdate)
                                            <div class="dropdown">
                                                <button type="button" class="btn btn-sm btn-icon btn-ghost-secondary" data-bs-toggle="dropdown" aria-label="{{ __('More actions') }}"><i class="ti ti-dots-vertical"></i></button>
                                                <div class="dropdown-menu dropdown-menu-end">
                                                    <form method="POST" action="{{ route('milestones.update', $milestone) }}">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="completed" value="{{ $milestone->isCompleted() ? 0 : 1 }}">
                                                        <button type="submit" class="dropdown-item">
                                                            <i class="ti {{ $milestone->isCompleted() ? 'ti-refresh' : 'ti-flag-check' }} icon dropdown-item-icon"></i>
                                                            {{ $milestone->isCompleted() ? __('Mark as not reached') : __('Mark as reached') }}
                                                        </button>
                                                    </form>
                                                    <a href="#edit-milestone-{{ $milestone->id }}" class="dropdown-item" data-bs-toggle="collapse" role="button" aria-expanded="false"><i class="ti ti-pencil icon dropdown-item-icon"></i> {{ __('Edit') }}</a>
                                                    <div class="dropdown-divider"></div>
                                                    <form method="POST" action="{{ route('milestones.destroy', $milestone) }}" data-confirm="{{ __('Delete this milestone? Its tasks stay in the project.') }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="dropdown-item text-danger"><i class="ti ti-trash icon dropdown-item-icon"></i> {{ __('Delete') }}</button>
                                                    </form>
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    <div class="d-flex align-items-center gap-2 mt-3">
                                        <div class="progress progress-sm flex-fill" role="progressbar" aria-valuenow="{{ $progress }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $milestone->name }}">
                                            <div class="progress-bar bg-{{ $milestone->isCompleted() ? 'green' : $project->color }}" style="width: {{ $progress }}%"></div>
                                        </div>
                                        <span class="text-secondary small text-nowrap">{{ __(':done of :total tasks done', ['done' => $milestone->done_tasks_count, 'total' => $milestone->tasks_count]) }}</span>
                                    </div>

                                    @if ($milestone->tasks->isNotEmpty())
                                        <div class="list-group list-group-flush mt-2 mx-n3">
                                            @foreach ($milestone->tasks->take(6) as $task)
                                                <a href="{{ route('tasks.show', $task) }}" class="list-group-item list-group-item-action py-2 d-flex align-items-center gap-2">
                                                    <i class="ti {{ $task->status->icon() }} text-{{ $task->status->color() }}"></i>
                                                    <span @class(['flex-fill text-truncate', 'text-secondary text-decoration-line-through' => $task->status === TaskStatus::Done])>{{ $task->title }}</span>
                                                    <x-due-date :date="$task->due_date" :overdue="$task->isOverdue()" :done="$task->status === TaskStatus::Done" />
                                                    @if ($task->assignee)<x-avatar :user="$task->assignee" size="xs" />@endif
                                                </a>
                                            @endforeach
                                        </div>
                                        @if ($milestone->tasks->count() > 6)
                                            <a href="{{ route('projects.tasks.index', [$project, 'milestone' => $milestone->id]) }}" class="small">{{ __('View all :count tasks', ['count' => $milestone->tasks->count()]) }}</a>
                                        @endif
                                    @endif

                                    @can('work', $project)
                                        <a href="{{ route('projects.tasks.create', [$project, 'milestone' => $milestone->id]) }}" class="btn btn-sm btn-ghost-primary mt-2"><i class="ti ti-plus icon"></i> {{ __('Add task') }}</a>
                                    @endcan

                                    @if ($canUpdate)
                                        <form method="POST" action="{{ route('milestones.update', $milestone) }}" id="edit-milestone-{{ $milestone->id }}" class="collapse border-top pt-3 mt-3">
                                            @csrf
                                            @method('PATCH')
                                            <div class="row g-2">
                                                <div class="col-md-5"><input type="text" name="name" value="{{ $milestone->name }}" required maxlength="150" class="form-control" aria-label="{{ __('Name') }}"></div>
                                                <div class="col-md-4"><input type="text" name="description" value="{{ $milestone->description }}" maxlength="255" class="form-control" placeholder="{{ __('Description') }}" aria-label="{{ __('Description') }}"></div>
                                                <div class="col-md-3"><input type="date" name="due_date" value="{{ $milestone->due_date?->toDateString() }}" class="form-control" aria-label="{{ __('Due date') }}"></div>
                                            </div>
                                            <div class="d-flex mt-2"><button type="submit" class="btn btn-primary btn-sm ms-auto">{{ __('Save milestone') }}</button></div>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($unplannedCount > 0)
                <a href="{{ route('projects.tasks.index', [$project, 'milestone' => 'none']) }}" class="d-block text-secondary small mt-3">
                    <i class="ti ti-info-circle"></i> {{ trans_choice('{1} 1 task is not part of any milestone.|[2,*] :count tasks are not part of any milestone.', $unplannedCount, ['count' => $unplannedCount]) }}
                </a>
            @endif
        </div>

        @if ($canUpdate)
            <div class="col-lg-4">
                <form method="POST" action="{{ route('projects.milestones.store', $project) }}" class="card">
                    @csrf
                    <div class="card-header"><h3 class="card-title">{{ __('Add milestone') }}</h3></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label required" for="name">{{ __('Name') }}</label>
                            <input id="name" name="name" type="text" value="{{ old('name') }}" required maxlength="150" placeholder="{{ __('e.g. Pilot group live') }}" @class(['form-control', 'is-invalid' => $errors->has('name')])>
                            <x-field-error name="name" />
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="description">{{ __('Description') }}</label>
                            <input id="description" name="description" type="text" value="{{ old('description') }}" maxlength="255" class="form-control">
                        </div>
                        <div>
                            <label class="form-label" for="due_date">{{ __('Due date') }}</label>
                            <input id="due_date" name="due_date" type="date" value="{{ old('due_date') }}" @class(['form-control', 'is-invalid' => $errors->has('due_date')])>
                            <x-field-error name="due_date" />
                        </div>
                    </div>
                    <div class="card-footer d-flex">
                        <button type="submit" class="btn btn-primary ms-auto"><i class="ti ti-plus icon"></i> {{ __('Add milestone') }}</button>
                    </div>
                </form>
            </div>
        @endif
    </div>
</x-layouts.app>
