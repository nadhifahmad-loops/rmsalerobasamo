<?php

namespace App\Http\Requests\Orders;

use App\Support\TenantContext;
use Illuminate\Validation\Rule;

class AddOrderItemRequest extends OrderRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'product_id' => [
                'required',
                'integer',
                Rule::exists('products', 'id')->where('tenant_id', app(TenantContext::class)->requireId()),
            ],
            'product_variant_id' => [
                'required',
                'integer',
                Rule::exists('product_variants', 'id')->where('tenant_id', app(TenantContext::class)->requireId()),
            ],
            'quantity' => $this->quantityRules(),
            'notes' => $this->notesRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'quantity.min' => 'Jumlah minimal satu.',
            'quantity.max' => 'Jumlah melebihi batas yang diizinkan.',
        ];
    }
}
