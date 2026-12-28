<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name', 'email', 'password', 'role', 'divisi_id', 'is_active',
    'must_change_password', 'menu_akses', 'plant', 'jabatan_id',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'must_change_password' => 'boolean',
            'last_login_at' => 'datetime',
            'menu_akses' => 'array',
        ];
    }

    public function divisi(): BelongsTo
    {
        return $this->belongsTo(Divisi::class);
    }

    public function setaraAdmin(): bool
    {
        return in_array($this->role, ['admin', 'pimpinan'], true);
    }

    public function jabatan(): BelongsTo
    {
        return $this->belongsTo(Jabatan::class);
    }

    // null = belum diatur, semua menu boleh
    public function bolehMenu(string $key): bool
    {
        return $this->menu_akses === null || in_array($key, $this->menu_akses, true);
    }

    // halaman pertama setelah login: menu pertama yang boleh dibuka
    public function halamanAwal(): string
    {
        foreach (config('menu') as $key => $menu) {
            $cocokRole = $this->role === 'pimpinan' || $menu['grup'] !== 'pimpinan';

            if ($cocokRole && $this->bolehMenu($key)) {
                return $menu['url'];
            }
        }

        return '/';
    }
}
