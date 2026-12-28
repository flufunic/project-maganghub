<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Analisa penyebab (5 Why, 4M+1E) dan countermeasure untuk satu RRF terverifikasi. */
class RrfAnalysis extends Model
{
    public const LAMPIRAN = ['corrective', 'preventive_foto', 'berulang_foto'];

    protected $table = 'rrf_analyses';

    protected $fillable = [
        'rrf_id',
        'jenis_problem', 'faktor', 'kategori_4m', 'temporary_action', 'cek_4m',
        'why_1', 'why_2', 'why_3', 'why_4', 'why_5', 'root_cause',
        'cm_what', 'cm_why', 'cm_where', 'cm_when', 'cm_who', 'cm_how',
        'pic_followup', 'target_selesai', 'evaluasi', 'hasil',
        'part_name', 'part_no', 'corrective', 'preventive_text', 'preventive_foto', 'berulang_text', 'berulang_foto','corrective_text',
    ];

    protected $casts = [
        'target_selesai'  => 'date',
        'cek_4m'          => 'array',
        'corrective'      => 'array',
        'preventive_foto' => 'array',
        'berulang_foto'   => 'array',
    ];

    /** Daftar gambar [path, ket] ditambah url untuk ditampilkan. */
    public function lampiran(string $kolom): array
    {
        return collect($this->{$kolom})->map(fn ($f) => $f + ['url' => '/storage/' . $f['path']])->values()->all();
    }
}
