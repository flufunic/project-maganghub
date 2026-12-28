<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Jabatan extends Model
{
    protected $fillable = ['nama', 'role', 'menu_akses'];

    protected $casts = ['menu_akses' => 'array'];
}
