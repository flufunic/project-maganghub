<?php

namespace App\Support;

use App\Models\Machine;
use App\Models\MachineCategory;
use App\Models\MachineType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Sinkronisasi data mesin dari API QMOS.
 *
 *  - Kategori                 -> machine_categories
 *  - 1 No. Asset (per plant)  -> 1 jenis (machine_types)
 *  - 1 baris QMOS             -> 1 unit  (machines)
 *  - Identitas unit           -> id QMOS -> No Mesin -> (asset + urutan)  => di-UPDATE, bukan dobel
 *  - QR/barcode               -> qr_content dari QMOS (fallback: No Mesin)
 *  - Data belum lengkap       -> TETAP masuk (No Mesin "QMOS-id", asset "NA-...")
 *  - Unit hilang di QMOS      -> soft delete (kalau $prune aktif, dengan batas aman)
 *  - Unit muncul lagi di QMOS -> otomatis di-restore
 *  - Kolom milik user (zona)  -> TIDAK ditimpa
 */
class QmosSync
{
    public static function key($k): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower((string) $k));
    }

    private static function clean($v): string
    {
        if ($v === null || is_array($v) || is_object($v)) {
            return '';
        }
        if (is_bool($v)) {
            return $v ? '1' : '';
        }
        if (is_float($v) && floor($v) == $v) {
            return (string) (int) $v;
        }

        $s = trim(preg_replace('/\s+/u', ' ', (string) $v));

        if (preg_match('/^\d+\.0+$/', $s)) {
            $s = (string) (int) $s;
        }

        return $s;
    }

    /** Objek bersarang dari API (division, line) -> nilai datar */
    private static function flatten(array $raw): array
    {
        foreach (['division', 'line'] as $k) {
            if (isset($raw[$k]) && is_array($raw[$k])) {
                $raw["{$k}_code"] = $raw[$k]['code'] ?? null;
                $raw[$k]          = $raw[$k]['name'] ?? ($raw[$k]['code'] ?? null);
            }
        }

        // QMOS: "id" = id unit di QMOS (dipakai kalau qmos_machine_id tidak dikirim)
        if (!array_key_exists('qmos_machine_id', $raw) && isset($raw['id']) && array_key_exists('machine_no', $raw)) {
            $raw['qmos_machine_id'] = $raw['id'];
        }

        return $raw;
    }

    public static function columnsOf(array $raw): array
    {
        $have = [];
        foreach ($raw as $k => $v) {
            $have[self::key($k)] = true;
        }

        $found = [];
        foreach (config('qmos.fields', []) as $field => $candidates) {
            foreach ($candidates as $c) {
                if (isset($have[$c])) {
                    $found[] = $field;
                    break;
                }
            }
        }

        return $found;
    }

    public static function normalize(array $raw): array
    {
        $raw = self::flatten($raw);

        $norm = [];
        foreach ($raw as $k => $v) {
            $nk = self::key($k);
            if (!array_key_exists($nk, $norm)) {
                $norm[$nk] = $v;
            }
        }

        $out = [];
        foreach (config('qmos.fields', []) as $field => $candidates) {
            $out[$field] = null;
            foreach ($candidates as $c) {
                if (array_key_exists($c, $norm) && self::clean($norm[$c]) !== '') {
                    $out[$field] = self::clean($norm[$c]);
                    break;
                }
            }
        }

        $no = $out['no_mesin'];

        $out['plant'] = $out['plant'] ?? (config('qmos.plant') ?: '');

        if ($out['no_asset'] === null && $no !== null && preg_match('#/(\d+)-\d+$#', $no, $m)) {
            $out['no_asset'] = $m[1];
        }

        $out['qmos_no'] = $out['qmos_no'] !== null && ctype_digit($out['qmos_no'])
            ? (int) $out['qmos_no']
            : null;

        $out['qmos_id'] = $out['qmos_id'] !== null && ctype_digit($out['qmos_id'])
            ? (int) $out['qmos_id']
            : null;

        $out['urutan'] = $out['urutan'] !== null && ctype_digit($out['urutan'])
            ? (int) $out['urutan']
            : ($no !== null && preg_match('#-(\d+)$#', $no, $m) ? (int) $m[1] : null);

        $out['tahun'] = $no !== null && preg_match('#/(\d{4})/#', $no, $m) ? (int) $m[1] : null;

        // QR = qr_content dari QMOS; kalau tidak ada, pakai No Mesin
        $out['barcode'] = $out['barcode'] ?? $no;

        // is_active: boolean asli dari API; kalau tidak ada kolomnya -> aktif
        $out['is_active'] = array_key_exists('isactive', $norm)
            ? filter_var($norm['isactive'], FILTER_VALIDATE_BOOLEAN)
            : true;

        return $out;
    }

    /**
     * @param bool $prune soft delete unit yang sudah tidak ada di QMOS
     * @param bool $force lewati batas aman penghapusan (25% dari total unit, minimal 20)
     */
    public static function run(array $rows, bool $prune = false, bool $force = false): array
    {
        
        $firstRow = $rows ? reset($rows) : null;

        if (is_array($firstRow) && !in_array('no_mesin', self::columnsOf($firstRow), true)) {
            throw new InvalidArgumentException('Kolom "No Mesin" (machine_no) tidak ditemukan di data QMOS.');
        }

        return DB::transaction(function () use ($rows, $prune, $force) {
            $started = now()->startOfSecond();

            $stats = [
                'rows'           => 0,
                'types_new'      => 0,
                'units_new'      => 0,
                'units_updated'  => 0,
                'units_restored' => 0,
                'pruned'         => 0,
                'pruned_rows'    => [],
                'warnings'       => [],
            ];

            $types   = [];
            $cats    = [];
            $touched = [];
            $seen    = [];

            $nomorMasuk = [];
            foreach ($rows as $raw) {
                if (is_array($raw) && ($no = self::normalize($raw)['no_mesin']) !== null) {
                    $nomorMasuk[mb_strtolower($no)] = true;
                }
            }

            foreach ($rows as $raw) {
                if (!is_array($raw)) {
                    continue;
                }

                $stats['rows']++;
                $r = self::normalize($raw);

                // No Mesin kosong: tetap dimasukkan, pakai id QMOS (atau hash isi baris) sebagai nomor sementara
                if ($r['no_mesin'] === null) {
                    $r['no_mesin'] = $r['qmos_id'] !== null
                        ? 'QMOS-' . $r['qmos_id']
                        : 'QMOS-' . strtoupper(substr(md5(json_encode($raw)), 0, 10));
                    $r['barcode'] ??= $r['no_mesin'];
                }

                // No. Aset kosong: tetap masuk, dikelompokkan per divisi + kategori + nama
                if ($r['no_asset'] === null) {
                    $r['no_asset'] = 'NA-' . substr(md5(mb_strtolower("{$r['divisi']}|{$r['kategori']}|{$r['nama_mesin']}")), 0, 8);
                }

                $type = self::syncType($r, $types, $cats, $stats);
                $touched[$type->id] = true;

                self::syncUnit($r, $type, $touched, $seen, $stats, $nomorMasuk);
            }

            /* ---------- HAPUS (SOFT DELETE) UNIT YANG SUDAH TIDAK ADA DI QMOS ---------- */
            if ($prune) {
                $gone = Machine::query()
                    ->with('type:id,no_asset')
                    ->where(function ($q) use ($started) {
                        $q->whereNull('qmos_synced_at')->orWhere('qmos_synced_at', '<', $started);
                    })
                    ->get();

                $batas = max(20, (int) ceil(Machine::count() * 0.25));

                if (!$force && $gone->count() > $batas) {
                    $stats['warnings'][] = "Penghapusan dibatalkan: {$gone->count()} unit akan terhapus (batas aman {$batas}). "
                        . 'Cek dulu data QMOS, atau jalankan: php artisan qmos:sync --prune --force';
                } else {
                    foreach ($gone as $g) {
                        if ($g->machine_type_id) {
                            $touched[$g->machine_type_id] = true;
                        }

                        $stats['pruned_rows'][] = [
                            'no_mesin' => $g->no_kontrol,
                            'nama'     => $g->nama_mesin,
                            'no_asset' => $g->type?->no_asset,
                        ];
                    }

                    $stats['pruned'] = $gone->count();

                    if ($gone->isNotEmpty()) {
                        Machine::whereIn('id', $gone->pluck('id'))->delete(); // soft delete
                    }
                }
            }

            self::refreshTypes(array_keys($touched));

            return $stats;
        });
    }

    private static function syncCategory(?string $nama, array &$cache): ?MachineCategory
    {
        if ($nama === null) {
            return null;
        }

        $k = mb_strtolower($nama);

        return $cache[$k] ??= MachineCategory::firstOrCreate(['nama' => $nama]);
    }

    private static function syncType(array $r, array &$cache, array &$cats, array &$stats): MachineType
    {
        $key   = $r['plant'] . '|' . $r['no_asset'];
        $fresh = !isset($cache[$key]);

        if ($fresh) {
            $type = MachineType::withTrashed()->firstOrNew([
                'plant'    => $r['plant'],
                'no_asset' => $r['no_asset'],
            ]);

            if (!$type->exists) {
                $type->fill(['qty' => 0]);
                $stats['types_new']++;
            } elseif ($type->trashed()) {
                $type->restore();
            }

            $type->qmos_synced_at = now();
        } else {
            $type = $cache[$key];
        }

        if ($r['divisi'] !== null) {
            $type->divisi = $r['divisi'];
        }

        if ($r['divisi_kode'] !== null) {
            $type->divisi_kode = $r['divisi_kode'];
        }

        if ($r['tipe_mesin'] !== null) {
            $type->tipe_mesin = $r['tipe_mesin'];
        }

        if ($cat = self::syncCategory($r['kategori'], $cats)) {
            $type->machine_category_id = $cat->id;
        }

        if ($r['nama_mesin'] !== null) {
            $type->nama_alat = $r['nama_mesin'];
        } elseif (blank($type->nama_alat)) {
            $type->nama_alat = 'Nama belum ada di QMOS';
        }

        if (blank($type->no_kontrol_raw)) {
            $type->no_kontrol_raw = $r['no_mesin'];
        }

        if ($type->isDirty()) {
            $type->save();
        }

        $cache[$key] = $type;

        return $type;
    }

    private static function syncUnit(array $r, MachineType $type, array &$touched, array &$seen, array &$stats, array $nomorMasuk): void
    {
        // 1) No Mesin
        $m = Machine::withTrashed()->where('no_kontrol', $r['no_mesin'])->first();

        if ($m && isset($seen[$m->id])) {
            $stats['warnings'][] = "No Mesin kembar di QMOS: {$r['no_mesin']}";
            return;
        }

        // baris lain cuma boleh dipakai kalau nomornya memang sudah tidak ada di QMOS
        $boleh = fn (?Machine $x) => $x
            && !isset($seen[$x->id])
            && !isset($nomorMasuk[mb_strtolower($x->no_kontrol)]);

        // 2) ID QMOS (untuk No Mesin yang diganti)
        if (!$m && $r['qmos_id'] !== null) {
            $calon = Machine::withTrashed()->where('qmos_machine_id', $r['qmos_id'])->first();
            $m = $boleh($calon) ? $calon : null;
        }

        // 3) asset + urutan
        if (!$m && $r['urutan'] !== null && !str_starts_with($r['no_asset'], 'NA-')) {
            $m = Machine::withTrashed()
                ->where('machine_type_id', $type->id)
                ->where('urutan', $r['urutan'])
                ->get()
                ->first($boleh);
        }

        // lepaskan ID QMOS dari baris lama supaya tidak dobel
        if ($r['qmos_id'] !== null) {
            Machine::withTrashed()
                ->where('qmos_machine_id', $r['qmos_id'])
                ->when($m, fn ($q) => $q->whereKeyNot($m->id))
                ->update(['qmos_machine_id' => null]);
        }

        $data = [
            'machine_type_id'  => $type->id,
            'no_kontrol'       => $r['no_mesin'],
            'qmos_no'          => $r['qmos_no'] ?? $m?->qmos_no,
            'qmos_machine_id'  => $r['qmos_id'] ?? $m?->qmos_machine_id,
            'barcode'          => $r['barcode'],
            'urutan'           => $r['urutan'],
            'tahun'            => $r['tahun'],
            'nama_mesin'       => $r['nama_mesin'] ?? $m?->nama_mesin,
            'tipe_mesin'       => $r['tipe_mesin'] ?? $m?->tipe_mesin,
            'brand'            => $r['brand'] ?? $m?->brand,
            'post_no'          => $r['post_no'] ?? $m?->post_no,
            'line'             => $r['line'] ?? $m?->line,
            'placement_status' => $r['placement'] ?? $m?->placement_status,
            'is_active'        => $r['is_active'],
        ];

        // belum ada -> unit baru
        if (!$m) {
            $new = Machine::create($data + ['qmos_synced_at' => now()]);
            $seen[$new->id] = true;
            $stats['units_new']++;

            return;
        }

        // sudah ada -> UPDATE (zona tidak disentuh)
        if ($m->machine_type_id && (int) $m->machine_type_id !== (int) $type->id) {
            $touched[$m->machine_type_id] = true;
        }

        $wasTrashed = $m->trashed();
        if ($wasTrashed) {
            $m->restore();
            $stats['units_restored']++;
        }

        $m->fill($data);

        if ($m->isDirty() && !$wasTrashed) {
            $stats['units_updated']++;
        }

        $m->qmos_synced_at = now();
        $m->save();

        $seen[$m->id] = true;
    }

    private static function refreshTypes(array $ids): void
    {
        foreach ($ids as $id) {
            $type = MachineType::withTrashed()->find($id);
            if (!$type) {
                continue;
            }

            $units = Machine::where('machine_type_id', $id)
                ->orderBy('urutan')
                ->orderBy('no_kontrol')
                ->pluck('no_kontrol');

            if ($units->isEmpty()) {
                if (!$type->trashed()) {
                    $type->delete();
                }
                continue;
            }

            $first = $units->first();
            $last  = $units->last();

            $type->qty            = $units->count();
            $type->no_kontrol_raw = $first === $last ? $first : $first . ' s/d ' . Str::afterLast($last, '/');
            $type->save();
        }
    }
}