<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MtcWeeklySetting extends Model
{
    protected $table = 'mtc_weekly_settings';

    protected $fillable = [
        'tahun', 'bulan', 'lantai', 'plant', 'jumlah_mesin', 'waktu_normal',
        'target_eff_mesin', 'target_eff_waktu', 'target_mttr', 'hari_libur',
    ];

    protected $casts = [
        'jumlah_mesin'     => 'integer',
        'waktu_normal'     => 'integer',
        'target_eff_mesin' => 'float',
        'target_eff_waktu' => 'float',
        'target_mttr'      => 'float',
        'hari_libur'       => 'array',
    ];
}