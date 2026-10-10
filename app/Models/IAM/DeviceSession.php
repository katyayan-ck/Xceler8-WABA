<?php

namespace App\Models\IAM;

use App\Models\BaseModel;

/**
 * The mobile-app device a Sanctum token is bound to (`device_id:<id>` ability); checked by `validate_device`, listed and signed out on My account (DEC-107).
 */
class DeviceSession extends BaseModel
{
    protected $table = 'xlr8_iam_device_session';

    protected $fillable = [
        'user_id',
        'device_id',
        'device_name',
        'platform',
        'last_active_at',
    ];
}
