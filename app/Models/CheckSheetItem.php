<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CheckSheetItem extends Model
{
    use SoftDeletes;

    public const FREKUENSI = ['daily', 'weekly', 'monthly'];

    protected $fillable = [
        'check_sheet_id',
        'no',
        'inspection_point',
        'condition',
        'method',
        'shift',
        'frekuensi',
    ];

    protected function casts(): array
    {
        return [
            'no' => 'integer',
        ];
    }

    public function checkSheet(): BelongsTo
    {
        return $this->belongsTo(CheckSheet::class)->withTrashed();
    }

    public function checklists(): HasMany
    {
        return $this->hasMany(CheckSheetChecklist::class);
    }

    public function abnormalities(): HasMany
    {
        return $this->hasMany(CheckSheetAbnormality::class, 'check_sheet_item_id');
    }

    /**
     * Tanggal JANGKAR (awal blok) sesuai frekuensi.
     * daily   -> tanggal itu sendiri
     * weekly  -> tgl 1 / 8 / 15 / 22 / 29 pada bulan yang sama
     * monthly -> tgl 1 bulan itu
     */
    public static function anchorTanggal(?string $frekuensi, $tanggal): string
    {
        $t = Carbon::parse($tanggal)->startOfDay();

        return match ($frekuensi) {
            'weekly'  => $t->copy()->day((int) floor(($t->day - 1) / 7) * 7 + 1)->toDateString(),
            'monthly' => $t->copy()->startOfMonth()->toDateString(),
            default   => $t->toDateString(),
        };
    }

    /**
     * Rentang blok [mulai, akhir] yang memuat $tanggal.
     * daily   -> [tgl, tgl]
     * weekly  -> blok 7 hari (1-7, 8-14, 15-21, 22-28, 29-akhir bulan)
     * monthly -> 1 bulan penuh
     */
    public static function rentangBlok(?string $frekuensi, $tanggal): array
    {
        $mulai = self::anchorTanggal($frekuensi, $tanggal);
        $m = Carbon::parse($mulai)->startOfDay();

        $akhir = match ($frekuensi) {
            'weekly'  => $m->copy()->addDays(6)
                ->min($m->copy()->endOfMonth()->startOfDay())
                ->toDateString(),
            'monthly' => $m->copy()->endOfMonth()->toDateString(),
            default   => $mulai,
        };

        return [$mulai, $akhir];
    }

    /** Daftar tanggal jangkar item ini dalam satu bulan (daily = kosong) */
    public static function daftarAnchor(?string $frekuensi, int $tahun, int $bulan): array
    {
        $awal = Carbon::create($tahun, $bulan, 1)->startOfDay();

        return match ($frekuensi) {
            'weekly'  => array_map(
                fn ($d) => $awal->copy()->day($d)->toDateString(),
                range(1, $awal->daysInMonth, 7)
            ),
            'monthly' => [$awal->toDateString()],
            default   => [],
        };
    }
}