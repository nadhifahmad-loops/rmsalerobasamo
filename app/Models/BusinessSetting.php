<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class BusinessSetting extends Model
{
    use BelongsToTenant;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'business_name',
        'address',
        'phone',
        'logo_path',
        'receipt_footer',
        'tax_enabled',
        'tax_rate',
        'service_charge_enabled',
        'service_charge_rate',
        'timezone',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'tax_enabled' => 'boolean',
            'tax_rate' => 'integer',
            'service_charge_enabled' => 'boolean',
            'service_charge_rate' => 'integer',
        ];
    }
}
