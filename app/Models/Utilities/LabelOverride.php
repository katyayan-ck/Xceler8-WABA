<?php

declare(strict_types=1);

namespace App\Models\Utilities;

use App\Models\BaseModel;
use App\Services\Utils\LabelOverrideService;
use Illuminate\Database\Eloquent\SoftDeletes;
use OwenIt\Auditing\Auditable as AuditableTrait;
use OwenIt\Auditing\Contracts\Auditable;

/**
 * One form-label override (DEC-212): the text shown instead of `resources/lang/{locale}/{group}.php` → `{key}`.
 * Written only through `LabelOverrideService` (DEC-177); every change is audited.
 *
 * @property int $id
 * @property string $locale
 * @property string $group
 * @property string $key
 * @property string $label
 */
class LabelOverride extends BaseModel implements Auditable
{
    use AuditableTrait;
    use SoftDeletes;

    protected $table = 'xlr8_utils_label_overrides';

    protected $fillable = ['locale', 'group', 'key', 'label'];

    protected string $entityService = LabelOverrideService::class;
}
