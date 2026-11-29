<?php

namespace App\Http\Requests\Platform;

use App\Models\Tenant;
use Illuminate\Validation\Rule;

class UpdateTenantStatusRequest extends PlatformRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in([
                Tenant::STATUS_ACTIVE,
                Tenant::STATUS_SUSPENDED,
                Tenant::STATUS_INACTIVE,
            ])],
        ];
    }
}
