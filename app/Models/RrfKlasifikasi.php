<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RrfKlasifikasi extends Model
{
    protected $table = 'rrf_klasifikasis';

    protected $fillable = ['rrf_id', 'kategori'];
}