<?php

namespace App\Http\Requests;

use App\Models\Project;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class ImportProjectRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request: starting projects for a new one,
     * or working on the project when adding to an existing one.
     */
    public function authorize(): bool
    {
        $project = $this->route('project');

        return $project instanceof Project ? Gate::allows('work', $project) : Gate::allows('create', Project::class);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:xlsx', 'max:5120'],
        ];
    }

    /**
     * Get the custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => __('Choose the filled-in Excel file to upload.'),
            'file.extensions' => __('Upload an Excel (.xlsx) file made from the template.'),
        ];
    }
}
