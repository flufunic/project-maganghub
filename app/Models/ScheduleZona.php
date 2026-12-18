<?php

namespace App\Models;

use App\Services\LaporanMesinService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * Pemetaan zona. Dipakai dua tempat:
 *  - Schedule Preventif: Nama Line menjadi nama baris jadwal (lewat ScheduleBaris::zona_id).
 *  - Laporan Problem Mesin: menentukan zona sebuah RRF (lihat LaporanMesinService::petaZona()).
 *
 * Syarat pencocokan sebuah baris dengan RRF:
 *  - kata_divisi : salah satu kata ada di DIVISI pelapor RRF  (kosong = tidak disyaratkan)
 *  - kata_kunci  : salah satu kata ada di LOKASI / nama mesin RRF (kosong = tidak disyaratkan)
 *  - kalau keduanya kosong, nama_line dipakai sebagai kata kunci lokasi.
 * Semua syarat yang terisi harus terpenuhi. Kalau beberapa baris cocok, baris dengan No paling kecil menang.
 *
 * Memakai soft delete: zona yang dihapus hanya diberi deleted_at,
 * barisnya tetap ada di database dan otomatis tidak muncul di query biasa.
 */
class ScheduleZona extends Model
{
    use SoftDeletes;

    protected $table = 'schedule_zonas';

    protected $fillable = ['no', 'zona', 'nama_line', 'kata_divisi', 'kata_kunci', 'jumlah_mesin'];

    /** "d52, d14; d74" -> ['d52', 'd14', 'd74'] (pisah koma, titik koma, atau baris baru). */
    public static function pecahKata(?string $teks): array
    {
        $mentah = preg_split('/[,;\n]+/u', (string) $teks) ?: [];

        return array_values(array_filter(
            array_map(fn ($k) => trim((string) $k), $mentah),
            fn ($k) => $k !== ''
        ));
    }

    /** Kata kunci DIVISI pelapor RRF. */
    public function daftarKataDivisi(): array
    {
        return self::pecahKata($this->kata_divisi);
    }

    /**
     * Kata kunci LOKASI / nama mesin RRF.
     * Kosong dan baris ini juga tanpa kata divisi -> memakai nama_line.
     * Kosong tapi ada kata divisi -> baris khusus divisi, tidak ada syarat lokasi.
     */
    public function daftarKataKunci(): array
    {
        $kata = self::pecahKata($this->kata_kunci);

        if ($kata) {
            return $kata;
        }

        if (self::pecahKata($this->kata_divisi)) {
            return [];
        }

        $nama = trim((string) $this->nama_line);

        return $nama !== '' ? [$nama] : [];
    }

    /**
     * Rapikan nomor urut semua baris aktif agar selalu mengikuti urutan zona
     * (Zona 1 -> 2 -> 3 -> 4 -> 5 -> ...), lalu urutan no lama & id di tiap zona.
     */
    public static function rapikanUrutan(): void
    {
        $urutanZona = array_flip(array_map('strval', array_keys(LaporanMesinService::zonaDivisi())));

        $rows = self::query()
            ->orderBy('no')
            ->orderBy('id')
            ->get(['id', 'no', 'zona']);

        if ($rows->isEmpty()) {
            return;
        }

        $sorted = $rows->sort(function ($a, $b) use ($urutanZona) {
            $za = LaporanMesinService::normalZona($a->zona) ?? '';
            $zb = LaporanMesinService::normalZona($b->zona) ?? '';

            $ia = $urutanZona[$za] ?? PHP_INT_MAX;
            $ib = $urutanZona[$zb] ?? PHP_INT_MAX;

            if ($ia !== $ib) {
                return $ia <=> $ib;
            }

            $cmpZona = strnatcasecmp($za, $zb);
            if ($cmpZona !== 0) {
                return $cmpZona;
            }

            return [(int) $a->no, (int) $a->id] <=> [(int) $b->no, (int) $b->id];
        })->values();

        $perubahan = [];
        foreach ($sorted as $index => $row) {
            $noBaru = $index + 1;
            if ((int) $row->no !== $noBaru) {
                $perubahan[$row->id] = $noBaru;
            }
        }

        if ($perubahan === []) {
            return;
        }

        DB::transaction(function () use ($perubahan) {
            foreach ($perubahan as $id => $noBaru) {
                self::where('id', $id)->update(['no' => $noBaru]);
            }
        });
    }
}