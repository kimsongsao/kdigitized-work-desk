<?php

namespace App\Http\Requests;

use App\Enums\ProjectStatus;
use App\Models\Project;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class UpdateProjectStatusRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('update', $this->route('project'));
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|Closure|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'status' => ['required', Rule::enum(ProjectStatus::class), function (string $attribute, mixed $value, Closure $fail) use ($project): void {
                $status = ProjectStatus::tryFrom((string) $value);

                if ($status !== null && ! $project->status->canTransitionTo($status)) {
                    $fail(__('A :from project cannot be moved to :to.', ['from' => $project->status->label(), 'to' => $status->label()]));
                }
            }],
        ];
    }
}
