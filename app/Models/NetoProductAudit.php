<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NetoProductAudit extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'neto_product_id',
        'neto_id',
        'sku',
        'field',
        'old_value',
        'new_value',
        'event_type',
        'sync_run_id',
        'created_at',
    ];

    protected $casts = [
        'old_value' => 'json',
        'new_value' => 'json',
        'created_at' => 'datetime',
    ];

    public function syncRun()
    {
        return $this->belongsTo(NetoSyncRun::class, 'sync_run_id');
    }

    public function product()
    {
        return $this->belongsTo(NetoProduct::class, 'neto_product_id');
    }
}
