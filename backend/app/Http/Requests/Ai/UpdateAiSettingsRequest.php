<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAiSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ai_enabled' => ['sometimes', 'boolean'],
            'monthly_income' => ['sometimes', 'numeric', 'min:0', 'max:9999999999'],
            'payday' => ['sometimes', 'integer', 'between:1,31'],
            'declared_debt' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }
}
