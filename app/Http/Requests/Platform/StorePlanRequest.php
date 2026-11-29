<?php

namespace App\Http\Requests\Platform;

use Illuminate\Validation\Rule;

class StorePlanRequest extends PlatformRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('subscription_plans', 'name')],
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9-]+$/', Rule::unique('subscription_plans', 'code')],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'integer', 'min:0', 'max:'.config('pos.catalog.max_price', 1_000_000_000)],
            'interval_months' => ['required', 'integer', 'min:1', 'max:24'],
            'is_active' => ['required', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:9999'],
        ];
    }
}
