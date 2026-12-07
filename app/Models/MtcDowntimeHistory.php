<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MtcDowntimeHistory extends Model
{
    protected $fillable = ['tahun', 'bulan', 'zona', 'menit', 'frekuensi', 'target'];
}