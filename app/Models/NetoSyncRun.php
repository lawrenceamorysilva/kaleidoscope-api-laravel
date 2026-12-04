<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NetoSyncRun extends Model
{
    use HasFactory;

    protected $fillable = [
        'started_at',
        'finished_at',
        'status',
        'items_received',
        'inserted',
        'updated',
        'unchanged',
        'skipped',
        'failed',
        'dso_items_received',
        'dso_inserted',
        'dso_updated',
        'dso_unchanged',
        'dso_skipped',
        'dso_failed',
        'error_message',
    ];

    protected $casts = [
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'items_received' => 'integer',
        'inserted' => 'integer',
        'updated' => 'integer',
        'unchanged' => 'integer',
        'skipped' => 'integer',
        'failed' => 'integer',
        'dso_items_received' => 'integer',
        'dso_inserted' => 'integer',
        'dso_updated' => 'integer',
        'dso_unchanged' => 'integer',
        'dso_skipped' => 'integer',
        'dso_failed' => 'integer',
    ];

    public function audits()
    {
        return $this->hasMany(NetoProductAudit::class, 'sync_run_id');
    }
}
