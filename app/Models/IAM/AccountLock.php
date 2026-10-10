<?php

namespace App\Models\IAM;

use App\Models\BaseModel;

/** A web-login lock after repeated wrong passwords (`locked_until`), written by AccountLockService (S4, DEC-100). */
class AccountLock extends BaseModel
{
    protected $table = 'xlr8_iam_account_lock';

    protected $fillable = [
        'user_id',
        'locked_until',
        'reason',
    ];
}
