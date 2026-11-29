@php
    use App\Enums\TaskStatus;
    use App\Enums\TicketPriority;
@endphp

<x-layouts.app :title="$task->exists ? __('Edit task') : __('New task')">
    <x-slot:header>
        <x-page-header :pretitle="$project->name" :title="$task->exists ? __('Edit task') : __('New task')" />
    </x-slot:header>

    <form method="POST" action="{{ $task->exists ? route('tasks.update', $task) : route('projects.tasks.store', $project) }}">
        @csrf
        @if ($task->exists)
            @method('PATCH')
        @endif

        <div class="row row-cards">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label required" for="title">{{ __('Title') }}</label>
                            <input id="title" name="title" type="text" value="{{ old('title', $task->title) }}" required maxlength="200" autofocus placeholder="{{ __('e.g. Configure the new firewall rules') }}" @class(['form-control', 'is-invalid' => $errors->has('title')])>
                            <x-field-error name="title" />
                        </div>
                        <div>
                            <label class="form-label" for="description">{{ __('Description') }}</label>
                            <textarea id="description" name="description" rows="8" maxlength="10000" placeholder="{{ __('Steps, links and the definition of done…') }}" @class(['form-control', 'is-invalid' => $errors->has('description')])>{{ old('description', $task->description) }}</textarea>
                            <x-field-error name="description" />
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="card">
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label" for="status">{{ __('Status') }}</label>
                            <select id="status" name="status" class="form-select">
                                @foreach (TaskStatus::cases() as $status)
                                    <option value="{{ $status->value }}" @selected(old('status', $task->status?->value) === $status->value)>{{ $status->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="priority">{{ __('Priority') }}</label>
                            <select id="priority" name="priority" class="form-select">
                                @foreach (TicketPriority::cases() as $priority)
                                    <option value="{{ $priority->value }}" @selected(old('priority', $task->priority?->value) === $priority->value)>{{ $priority->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="assignee_id">{{ __('Assignee') }}</label>
                            <select id="assignee_id" name="assignee_id" @class(['form-select', 'is-invalid' => $errors->has('assignee_id')])>
                                <option value="">{{ __('Unassigned') }}</option>
                                @foreach ($people as $person)
                                    <option value="{{ $person->id }}" @selected((int) old('assignee_id', $task->assignee_id) === $person->id)>{{ $person->name }}{{ $person->is(auth()->user()) ? ' '.__('(you)') : '' }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="assignee_id" />
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="milestone_id">{{ __('Milestone') }}</label>
                            <select id="milestone_id" name="milestone_id" @class(['form-select', 'is-invalid' => $errors->has('milestone_id')])>
                                <option value="">{{ __('No milestone') }}</option>
                                @foreach ($milestones as $milestone)
                                    <option value="{{ $milestone->id }}" @selected((int) old('milestone_id', $task->milestone_id) === $milestone->id)>{{ $milestone->name }}</option>
                                @endforeach
                            </select>
                            <x-field-error name="milestone_id" />
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-7">
                                <label class="form-label" for="due_date">{{ __('Due date') }}</label>
                                <input id="due_date" name="due_date" type="date" value="{{ old('due_date', $task->due_date?->toDateString()) }}" @class(['form-control', 'is-invalid' => $errors->has('due_date')])>
                                <x-field-error name="due_date" />
                            </div>
                            <div class="col-5">
                                <label class="form-label" for="story_points">{{ __('Story points') }}</label>
                                <input id="story_points" name="story_points" type="number" min="0" max="100" inputmode="numeric" value="{{ old('story_points', $task->story_points) }}" placeholder="—" @class(['form-control', 'is-invalid' => $errors->has('story_points')])>
                                <x-field-error name="story_points" />
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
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
                        <div>
                            <label class="form-label" for="ticket">{{ __('Related ticket') }} <span class="form-label-description">{{ __('Optional') }}</span></label>
                            <input id="ticket" name="ticket" type="text" value="{{ old('ticket', $task->ticket?->reference) }}" placeholder="HD-00042" @class(['form-control', 'is-invalid' => $errors->has('ticket_id')])>
                            <x-field-error name="ticket_id" />
                        </div>
                    </div>
                    <div class="card-footer d-flex">
                        <a href="{{ $task->exists ? route('tasks.show', $task) : route('projects.board', $project) }}" class="btn btn-link ms-auto">{{ __('Cancel') }}</a>
                        <button type="submit" class="btn btn-primary">{{ $task->exists ? __('Save task') : __('Add task') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</x-layouts.app>
