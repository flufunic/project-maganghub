<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\MtcZona;
use App\Models\ScheduleBaris;
use App\Models\ScheduleZona;
use App\Services\LaporanMesinService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * CRUD zona. Satu baris = satu line dengan zonanya.
 *  - Nama Line dipakai sebagai nama baris di jadwal (lewat ScheduleBaris::zona_id).
 *  - Kata divisi dicocokkan dengan divisi pelapor di RRF, kata kunci dengan lokasi / nama mesin RRF,
 *    untuk menentukan zona laporan. Keduanya kosong = memakai Nama Line sebagai kata kunci lokasi.
 *    Kalau beberapa baris cocok, baris dengan No paling kecil menang.
 * Zona harus tunggal (mis. 1-5 atau zona baru seperti 6), bukan gabungan seperti "3 & 4".
 */
class ScheduleZonaController extends Controller
{
    private function rules(): array
    {
        return [
            'no' => ['nullable', 'integer', 'min:1'],
            'zona' => ['required', 'string', 'max:20'],
            'zona_divisi' => ['nullable', 'string', 'max:100'],
            'nama_line' => ['required', 'string', 'max:150'],
            'kata_divisi' => ['nullable', 'string', 'max:500'],
            'kata_kunci' => ['nullable', 'string', 'max:1000'],
            'jumlah_mesin' => ['required', 'integer', 'min:0'],
        ];
    }

    private function normalisasiKodeZona(?string $zona): string
    {
        $teks = trim((string) $zona);
        $teks = preg_replace('/^zona\s+/iu', '', $teks) ?? $teks;

        return (string) (LaporanMesinService::normalZona($teks) ?? '');
    }

    private function validasiDanSimpanMasterZona(array $data): array
    {
        $kode = $this->normalisasiKodeZona($data['zona'] ?? '');

        if ($kode === '') {
            throw ValidationException::withMessages(['zona' => 'Zona wajib diisi.']);
        }

        if (str_contains($kode, '&') || str_contains($kode, ',')) {
            throw ValidationException::withMessages([
                'zona' => 'Zona harus tunggal (misal 1, 2, 3, 4, 5, atau 6), bukan gabungan seperti "3 & 4". Pisahkan jadi dua baris.',
            ]);
        }

        if (in_array($kode, ['ALL', 'ALL_TARGET', 'LAMA', '-'], true)) {
            throw ValidationException::withMessages([
                'zona' => 'Kode zona tersebut dicadangkan sistem, gunakan kode lain.',
            ]);
        }

        $dariConfig = [];
        foreach (config('mtc.zona_divisi', []) as $k => $v) {
            $dariConfig[(string) $k] = $v;
        }

        if (!array_key_exists($kode, $dariConfig) && Schema::hasTable('mtc_zonas')) {
            $sudahAda = MtcZona::where('kode', $kode)->first();
            $divisiInput = trim((string) ($data['zona_divisi'] ?? ''));

            if ($divisiInput !== '') {
                MtcZona::updateOrCreate(['kode' => $kode], ['divisi' => $divisiInput]);
            } elseif (!$sudahAda) {
                $kataDiv = ScheduleZona::pecahKata($data['kata_divisi'] ?? '');
                $divisi = $kataDiv ? ucfirst($kataDiv[0]) : trim((string) $data['nama_line']);
                MtcZona::create(['kode' => $kode, 'divisi' => $divisi]);
            }
        }

        unset($data['zona_divisi']);
        $data['zona'] = $kode;
        LaporanMesinService::clearZonaCache();

        return $data;
    }

    public function store(Request $request)
    {
        $data = $this->validasiDanSimpanMasterZona($request->validate($this->rules()));

        $zona = DB::transaction(function () use ($data) {
            $inputNo = $data['no'] ?? null;

            if ($inputNo === null) {
                $data['no'] = (int) ScheduleZona::max('no') + 1;
            } else {
                $targetNo = (int) $inputNo;
                if (ScheduleZona::where('no', $targetNo)->exists()) {
                    ScheduleZona::where('no', '>=', $targetNo)->increment('no');
                }
                $data['no'] = $targetNo;
            }

            $created = ScheduleZona::create($data);
            ScheduleZona::rapikanUrutan();

            return $created->fresh();
        });

        LaporanMesinService::clearZonaCache();

        return back()->with('success', "Zona {$zona->nama_line} berhasil ditambahkan.");
    }

    public function update(Request $request, ScheduleZona $zona)
    {
        $data = $this->validasiDanSimpanMasterZona($request->validate($this->rules()));

        DB::transaction(function () use ($data, $zona) {
            $inputNo = $data['no'] ?? null;
            $zonaBerubahTanpaUbahNo = $this->normalisasiKodeZona($zona->zona) !== $data['zona']
                && $inputNo !== null
                && (int) $inputNo === (int) $zona->no;

            if ($inputNo === null || $zonaBerubahTanpaUbahNo) {
                $data['no'] = (int) ScheduleZona::max('no') + 1;
            } else {
                $targetNo = (int) $inputNo;
                if (ScheduleZona::where('id', '!=', $zona->id)->where('no', $targetNo)->exists()) {
                    ScheduleZona::where('id', '!=', $zona->id)
                        ->where('no', '>=', $targetNo)
                        ->increment('no');
                }
                $data['no'] = $targetNo;
            }

            $zona->update($data);
            ScheduleZona::rapikanUrutan();
        });

        LaporanMesinService::clearZonaCache();

        return back()->with('success', "Zona {$zona->nama_line} berhasil diperbarui.");
    }

    public function destroy(ScheduleZona $zona)
    {
        $nama = $zona->nama_line;
        $kode = $this->normalisasiKodeZona($zona->zona);

        // baris jadwal yang memakai zona ini dilepas (nama kembali "Baris N"),
        // isian Plan-nya tetap aman
        ScheduleBaris::where('zona_id', $zona->id)->update(['zona_id' => null]);

        $zona->delete();
        ScheduleZona::rapikanUrutan();

        $dariConfig = array_map('strval', array_keys(config('mtc.zona_divisi', [])));
        if (
            $kode !== ''
            && !in_array($kode, $dariConfig, true)
            && Schema::hasTable('mtc_zonas')
            && !ScheduleZona::where('zona', $kode)->exists()
            && !Machine::where('zona', $kode)->exists()
        ) {
            MtcZona::where('kode', $kode)->delete();
        }

        LaporanMesinService::clearZonaCache();

        return back()->with('success', "Zona {$nama} berhasil dihapus.");
    }
}