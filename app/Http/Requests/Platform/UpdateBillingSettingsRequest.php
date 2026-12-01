<?php

namespace App\Http\Requests\Platform;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateBillingSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'grace_days' => ['required', 'integer', 'min:1', 'max:30'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'grace_days.required' => 'Masa tenggang wajib diisi.',
            'grace_days.integer' => 'Masa tenggang harus berupa bilangan bulat.',
            'grace_days.min' => 'Masa tenggang minimal 1 hari.',
            'grace_days.max' => 'Masa tenggang maksimal 30 hari.',
        ];
    }
}
