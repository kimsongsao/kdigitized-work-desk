<?php

namespace App\Http\Requests;

use App\Enums\Feature;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\Team;
use App\Models\User;
use App\Support\Tenancy;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('create', Project::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['sometimes', 'required', Rule::in([ProjectStatus::Planning->value, ProjectStatus::Active->value])],
            'color' => ['required', Rule::in(Team::Colors)],
            'owner_id' => ['required', 'integer', $this->eligibleUser()],
            'team_id' => $this->user()->organization->hasFeature(Feature::Teams)
                ? ['nullable', 'integer', app(Tenancy::class)->exists('teams')]
                : ['prohibited'],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'members' => ['array'],
            'members.*' => ['integer', 'distinct', $this->eligibleUser()],
        ];
    }

    /**
     * Ensure the value is the id of an active user who may work on projects.
     */
    protected function eligibleUser(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_numeric($value) || ! User::projectEligible()->whereKey((int) $value)->exists()) {
                $fail(__('The selected person cannot work on projects.'));
            }
        };
    }
}
