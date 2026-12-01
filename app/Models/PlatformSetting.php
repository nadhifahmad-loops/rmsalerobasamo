<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    public const KEY_GRACE_DAYS = 'billing.grace_days';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
    ];
}
