<?php

namespace App\Http\Requests\Platform;

use Illuminate\Validation\Rule;

class UpdatePlanRequest extends StorePlanRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rules = parent::rules();
        $plan = $this->route('plan');
        $planId = is_object($plan) ? $plan->getKey() : $plan;

        $rules['name'] = ['required', 'string', 'max:100', Rule::unique('subscription_plans', 'name')->ignore($planId)];
        $rules['code'] = ['required', 'string', 'max:50', 'regex:/^[a-z0-9-]+$/', Rule::unique('subscription_plans', 'code')->ignore($planId)];

        return $rules;
    }
}
