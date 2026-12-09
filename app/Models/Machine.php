<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Satu unit mesin = satu baris QMOS.
 *  - no_kontrol : "No Mesin" dari QMOS
 *  - urutan     : "Urutan asset" (identitas stabil unit di dalam satu asset)
 *  - barcode    : barcode QMOS (kalau QMOS tidak mengirim, diisi No Mesin)
 *  - zona       : diisi manual di aplikasi, tidak ditimpa sinkronisasi
 */
class Machine extends Model
{
    use SoftDeletes;

    protected $guarded = [];

    protected $casts = [
        'qmos_no'         => 'integer',
        'qmos_machine_id' => 'integer',
        'urutan'          => 'integer',
        'tahun'           => 'integer',
        'is_active'       => 'boolean',
        'qmos_synced_at'  => 'datetime',
    ];

    public function type(): BelongsTo
    {
        return $this->belongsTo(MachineType::class, 'machine_type_id');
    }

    /** Zona selalu string tanpa spasi; kosong disimpan NULL. */
    protected function zona(): Attribute
    {
        return Attribute::make(
            set: fn ($v) => ($v === null || trim((string) $v) === '') ? null : trim((string) $v),
        );
    }
}