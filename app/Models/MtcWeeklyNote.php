<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MtcWeeklyNote extends Model
{
    protected $table = 'mtc_weekly_notes';
    protected $fillable = ['tahun', 'bulan', 'lantai', 'minggu', 'cost_overtime', 'cost_spare', 'data'];

    protected $casts = [
        'cost_overtime' => 'integer',
        'cost_spare'    => 'integer',
        'data'          => 'array',
    ];

}