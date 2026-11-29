<?php

namespace App\Http\Requests;

use App\Enums\TaskStatus;
use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MoveTasksRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return Gate::allows('work', $this->route('project'));
    }

    /**
     * Get the validation rules that apply to the request: the column and the tasks in it, top to bottom.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'status' => ['required', Rule::enum(TaskStatus::class)],
            'tasks' => ['present', 'array', 'max:500'],
            'tasks.*' => ['integer', 'distinct', Rule::exists('tasks', 'id')->where('project_id', $project->id)],
        ];
    }
}
