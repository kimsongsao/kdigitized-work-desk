@php
    use App\Enums\ProjectStatus;

    $memberIds = array_map('intval', old('members', $project->exists ? $project->members->pluck('id')->all() : []));
    $ownerId = (int) old('owner_id', $project->owner_id);
@endphp

<x-layouts.app :title="$project->exists ? __('Edit project') : __('New project')">
    <x-slot:header>
        <x-page-header :pretitle="__('Projects')" :title="$project->exists ? $project->name : __('New project')">
            @unless ($project->exists)
                <x-slot:actions>
                    <a href="{{ route('projects.import.create') }}" class="btn btn-outline-primary"><i class="ti ti-file-spreadsheet icon"></i> {{ __('Import from Excel instead') }}</a>
                </x-slot:actions>
            @endunless
        </x-page-header>
    </x-slot:header>

    <form method="POST" action="{{ $project->exists ? route('projects.update', $project) : route('projects.store') }}">
        @csrf
        @if ($project->exists)
            @method('PATCH')
        @endif

        <div class="row row-cards">
            <div class="col-lg-7">
                <div class="card">
                    <div class="card-header"><h3 class="card-title">{{ __('Project') }}</h3></div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label required" for="name">{{ __('Name') }}</label>
                            <input id="name" name="name" type="text" value="{{ old('name', $project->name) }}" required maxlength="150" autofocus placeholder="{{ __('e.g. Office 365 migration') }}" @class(['form-control', 'is-invalid' => $errors->has('name')])>
                            <x-field-error name="name" />
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="description">{{ __('Goal and scope') }}</label>
                            <textarea id="description" name="description" rows="4" maxlength="5000" placeholder="{{ __('What will be delivered, and how do we know it is done?') }}" @class(['form-control', 'is-invalid' => $errors->has('description')])>{{ old('description', $project->description) }}</textarea>
                            <x-field-error name="description" />
                        </div>
                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label" for="start_date">{{ __('Start date') }}</label>
                                <input id="start_date" name="start_date" type="date" value="{{ old('start_date', $project->start_date?->toDateString()) }}" @class(['form-control', 'is-invalid' => $errors->has('start_date')])>
                                <x-field-error name="start_date" />
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label" for="due_date">{{ __('Due date') }}</label>
                                <input id="due_date" name="due_date" type="date" value="{{ old('due_date', $project->due_date?->toDateString()) }}" @class(['form-control', 'is-invalid' => $errors->has('due_date')])>
                                <x-field-error name="due_date" />
                            </div>
                        </div>
                        <div class="row g-3 mb-3">
                            <div @class(['col-sm-6' => $teams->isNotEmpty(), 'col-12' => $teams->isEmpty()])>
                                <label class="form-label required" for="owner_id">{{ __('Project owner') }}</label>
                                <select id="owner_id" name="owner_id" required @class(['form-select', 'is-invalid' => $errors->has('owner_id')])>
                                    @foreach ($people as $person)
                                        <option value="{{ $person->id }}" @selected($ownerId === $person->id)>{{ $person->name }} · {{ __($person->role->name) }}</option>
                                    @endforeach
                                </select>
                                <x-field-error name="owner_id" />
                            </div>
                            @if ($teams->isNotEmpty())
                                <div class="col-sm-6">
                                    <label class="form-label" for="team_id">{{ __('Team') }} <span class="form-label-description">{{ __('Optional') }}</span></label>
                                    <select id="team_id" name="team_id" @class(['form-select', 'is-invalid' => $errors->has('team_id')])>
                                        <option value="">{{ __('No team') }}</option>
                                        @foreach ($teams as $team)
                                            <option value="{{ $team->id }}" @selected((int) old('team_id', $project->team_id) === $team->id)>{{ $team->name }}</option>
                                        @endforeach
                                    </select>
                                    <x-field-error name="team_id" />
                                </div>
                            @endif
                        </div>
                        @unless ($project->exists)
                            <div class="mb-3">
                                <div class="form-label">{{ __('Start as') }}</div>
                                <div class="form-selectgroup">
                                    @foreach ([ProjectStatus::Planning, ProjectStatus::Active] as $status)
                                        <label class="form-selectgroup-item">
                                            <input type="radio" name="status" value="{{ $status->value }}" class="form-selectgroup-input" @checked(old('status', ProjectStatus::Planning->value) === $status->value)>
                                            <span class="form-selectgroup-label"><i class="ti {{ $status->icon() }} me-1"></i> {{ $status->label() }}</span>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endunless
                        <div class="form-label">{{ __('Color') }}</div>
                        <div class="row g-2">
                            @foreach (App\Models\Team::Colors as $color)
                                <div class="col-auto">
                                    <label class="form-colorinput">
                                        <input name="color" type="radio" value="{{ $color }}" class="form-colorinput-input" @checked(old('color', $project->color) === $color)>
                                        <span class="form-colorinput-color bg-{{ $color }}"></span>
                                    </label>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-5">
                <div class="card">
                    <div class="card-header">
                        <div>
                            <h3 class="card-title">{{ __('Members') }}</h3>
                            <div class="card-subtitle">{{ __('Members see the project and can be assigned tasks. The owner is always a member.') }}</div>
                        </div>
                    </div>
                    <div class="list-group list-group-flush overflow-auto" style="max-height: 28rem">
                        @forelse ($people as $person)
                            <label class="list-group-item d-flex align-items-center gap-3">
                                <input type="checkbox" name="members[]" value="{{ $person->id }}" class="form-check-input m-0" @checked(in_array($person->id, $memberIds, true))>
                                <x-avatar :user="$person" size="sm" />
                                <div class="flex-fill">
                                    <div>{{ $person->name }}</div>
                                    <div class="text-secondary small">{{ __($person->role->name) }}@if ($person->teams->isNotEmpty()) · {{ $person->teams->pluck('name')->implode(', ') }}@endif</div>
                                </div>
                            </label>
                        @empty
                            <div class="list-group-item text-secondary">{{ __('Nobody can work on projects yet. Give a role the project permissions first.') }}</div>
                        @endforelse
                    </div>
                    <x-field-error name="members.*" class="px-3 pb-2" />
                    <div class="card-footer d-flex">
                        <a href="{{ $project->exists ? route('projects.show', $project) : route('projects.index') }}" class="btn btn-link ms-auto">{{ __('Cancel') }}</a>
                        <button type="submit" class="btn btn-primary">{{ $project->exists ? __('Save project') : __('Create project') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </form>
</x-layouts.app>
