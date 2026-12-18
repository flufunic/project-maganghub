<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Daftar zona tambahan (di luar config/mtc.php 'zona_divisi')
 * yang ditambahkan langsung dari menu Zona & Mesin.
 */
class MtcZona extends Model
{
    protected $table = 'mtc_zonas';

    protected $fillable = ['kode', 'divisi'];
}
