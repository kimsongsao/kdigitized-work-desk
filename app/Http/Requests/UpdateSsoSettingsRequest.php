<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSsoSettingsRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request. Routes check organization.manage and the plan.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request. The client secret may be left empty to keep the saved one.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $hasSecret = filled($this->user()->organization->ssoConnection?->client_secret);

        return [
            'is_enabled' => ['boolean'],
            'label' => ['nullable', 'string', 'max:60'],
            'issuer' => ['required', 'url:https,http', 'max:2048'],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => [$hasSecret ? 'nullable' : 'required', 'string', 'max:2048'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'issuer' => __('issuer URL'),
            'client_id' => __('client ID'),
            'client_secret' => __('client secret'),
        ];
    }
}
