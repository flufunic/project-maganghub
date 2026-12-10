<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Jenis mesin = satu "No. Asset" di QMOS.
 * Semua kolom berasal dari QMOS (qty & no_kontrol_raw dihitung otomatis dari unit).
 */
class MachineType extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'qmos_synced_at' => 'datetime',
    ];

    /** Kode asset sementara "NA-..." tidak ditampilkan */
    public function getNoAssetAttribute($value)
    {
        return str_starts_with((string) $value, 'NA-') ? null : $value;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(MachineCategory::class, 'machine_category_id');
    }

    public function machines(): HasMany
    {
        return $this->hasMany(Machine::class);
    }
}