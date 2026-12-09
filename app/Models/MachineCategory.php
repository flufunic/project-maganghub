<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Kategori mesin dari QMOS: MACHINE, TFF, dst. */
class MachineCategory extends Model
{
    protected $guarded = [];

    public function types(): HasMany
    {
        return $this->hasMany(MachineType::class);
    }
}