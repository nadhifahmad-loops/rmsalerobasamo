<?php

namespace App\Http\Requests\Orders;

use App\Support\TenantContext;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends OrderRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'dining_table_id' => [
                'required',
                'integer',
                Rule::exists('dining_tables', 'id')->where('tenant_id', app(TenantContext::class)->requireId()),
            ],
            'notes' => $this->notesRules(),
        ];
    }
}
