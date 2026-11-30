<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Target downtime (menit per hari) per zona per bulan.
 * Target harian dihitung rata dari target_awal (hari ke-1) ke target_akhir (hari terakhir).
 */
class MtcDowntimeTarget extends Model
{
    protected $table = 'mtc_downtime_targets';

    protected $fillable = ['tahun', 'bulan', 'zona', 'target_awal', 'target_akhir'];
}