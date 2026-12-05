<?php

namespace App\Models\CRM;

use App\Models\BaseModel;
use App\Models\Traits\HasColumnTransformations;
use App\Models\User;

/**
 * One action on a quotation (sent, revised, approved…) with its actor.
 *
 * @property mixed $created_at
 *
 * Display-only (set by the quotation history screen, not columns, never saved):
 * @property mixed $version
 * @property mixed $financier_display
 * @property mixed $change_groups
 */
class QuoteAction extends BaseModel
{
    use HasColumnTransformations;

    protected $table = 'xlr8_crm_quote_actions';

    protected $fillable = [
        'quotation_no',
        'action_by',
        'action',
        'revision',
        'requested',
        'onroad',
        'status',
        'remarks',
    ];

    protected $casts = [];

    /** Add the action's casts to the inherited ones. */
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);

        $this->casts = array_merge($this->casts, [
            'requested' => 'array',
            'onroad' => 'decimal:2',
            'revision' => 'integer',
        ]);
    }

    protected array $columnTransformations = [
        'action' => 'trim',
        'status' => 'trim',
    ];

    /** The quotation (by `quotation_no`). */
    public function quotation()
    {
        return $this->belongsTo(Quotation::class, 'quotation_no', 'quotation_no');
    }

    /** The user who took the action. */
    public function actionBy()
    {
        return $this->belongsTo(User::class, 'action_by');
    }
}
