<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Analisa penyebab (5 Why, 4M+1E) dan countermeasure (5W+1H) untuk satu RRF terverifikasi. */
class RrfAnalysis extends Model
{
    protected $table = 'rrf_analyses';

    protected $fillable = [
        'rrf_id',
        'jenis_problem', 'faktor', 'kategori_4m', 'temporary_action', 'cek_4m',
        'why_1', 'why_2', 'why_3', 'why_4', 'why_5', 'root_cause',
        'cm_what', 'cm_why', 'cm_where', 'cm_when', 'cm_who', 'cm_how',
        'pic_followup', 'target_selesai', 'evaluasi', 'hasil',
    ];

    protected $casts = [
        'target_selesai' => 'date',
        'cek_4m'         => 'array',
    ];
}