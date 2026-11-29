<?php

namespace App\Http\Requests\Subscription;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class SubscriptionProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-subscription');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'proof' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,webp,pdf',
                'mimetypes:image/jpeg,image/png,image/webp,application/pdf',
                'max:'.(int) config('pos.billing.proof_max_kb', 5120),
            ],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proof.required' => 'Bukti pembayaran wajib diunggah.',
            'proof.mimes' => 'Format bukti harus JPG, PNG, WebP, atau PDF.',
            'proof.mimetypes' => 'Format bukti harus JPG, PNG, WebP, atau PDF.',
            'proof.max' => 'Ukuran bukti maksimal 5 MB.',
        ];
    }
}
