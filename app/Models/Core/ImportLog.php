<?php

namespace App\Models\Core;

use App\Models\User;
use App\Support\Import\ImportRegistry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * One import run (who, what, how many rows, result) — the one log table of every import (DEC-234), written only through
 * ImportLogService. `import_type` is a plain string: the ImportRegistry types plus the older ones below.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $filename
 * @property mixed $import_type
 * @property mixed $started_at
 * @property Carbon|null $completed_at
 * @property mixed $status
 * @property string|null $stored_path
 * @property int|null $total_records
 * @property int|null $processed_count
 * @property int|null $imported_count
 * @property int|null $skipped_count
 * @property int|null $errors_count
 * @property array<int|string, mixed>|null $errors
 * @property array<int|string, mixed>|null $warnings
 * @property array<int|string, mixed>|null $stats
 * @property string|null $error_message
 * @property int|null $duration_seconds
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class ImportLog extends Model
{
    use SoftDeletes;

    protected $table = 'import_logs';

    protected $fillable = [
        'user_id',
        'filename',
        'stored_path',
        'import_type',
        'total_records',
        'processed_count',
        'imported_count',
        'skipped_count',
        'errors_count',
        'errors',
        'warnings',
        'stats',
        'error_message',
        'status',
        'duration_seconds',
        'started_at',
        'completed_at',
    ];

    protected $casts = [
        'errors' => 'array',
        'warnings' => 'array',
        'stats' => 'array',
        'started_at' => 'datetime',
        'completed_at' => 'datetime',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    /**
     * Relationship with User
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Scope: Get successful imports
     */
    public function scopeSuccessful($query)
    {
        return $query->where('status', 'success');
    }

    /**
     * Scope: Get failed imports
     */
    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    /**
     * Scope: Get partial imports
     */
    public function scopePartial($query)
    {
        return $query->where('status', 'partial');
    }

    /**
     * Get import type label
     */
    public function getImportTypeLabel(): string
    {
        return match ($this->import_type) {
            'standard_users' => 'Standard Users',
            'rules_users' => 'Rules Users',
            'vehicle_definition' => 'Vehicle Definition',
            default => (string) (ImportRegistry::find((string) $this->import_type)['name'] ?? $this->import_type),
        };
    }

    /**
     * Get status badge class
     */
    public function getStatusBadgeClass()
    {
        return match ($this->status) {
            'success' => 'badge-success',
            'partial' => 'badge-warning',
            'failed' => 'badge-danger',
            default => 'badge-secondary',
        };
    }
}
