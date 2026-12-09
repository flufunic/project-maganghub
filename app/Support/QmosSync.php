<?php

namespace App\Support;

use App\Models\Machine;
use App\Models\MachineCategory;
use App\Models\MachineType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Sinkronisasi data mesin dari QMOS.
 *
 * Kolom QMOS: No. | Plant | Divisi | Kategori | No. Asset | Urutan asset | No Mesin | Nama Mesin
 *
 *  - Kategori                -> tabel machine_categories
 *  - 1 No. Asset (per plant) -> 1 jenis (machine_types)
 *  - 1 baris QMOS            -> 1 unit  (machines)
 *  - Identitas unit          -> No Mesin; kalau No Mesin berubah di QMOS, dicocokkan lewat (asset + Urutan asset)
 *  - Baris tanpa No Mesin    -> dilewati (otomatis masuk begitu QMOS mengisinya)
 *  - Nama Mesin kosong       -> tetap masuk, pakai penanda sementara
 *  - Upsert                  -> aman dijalankan berulang, tidak membuat duplikat
 *  - Kolom milik user (hanya zona) TIDAK ditimpa
 */
class QmosSync
{
    /* ---------------------------------------------------------------
     | NORMALISASI BARIS
     --------------------------------------------------------------- */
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

        // "1.0" dari hasil export spreadsheet -> "1"
        if (preg_match('/^\d+\.0+$/', $s)) {
            $s = (string) (int) $s;
        }

        return $s;
    }

    /** Field internal apa saja yang ditemukan di satu baris mentah */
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

    /** Ubah satu baris mentah QMOS jadi field internal */
    public static function normalize(array $raw): array
    {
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

        // cadangan: ambil dari pola No Mesin, mis. SC2/SW/MCN/2017/1-5 -> asset 1, urutan 5, tahun 2017
        if ($out['no_asset'] === null && $no !== null && preg_match('#/(\d+)-\d+$#', $no, $m)) {
            $out['no_asset'] = $m[1];
        }

        $out['qmos_no'] = $out['qmos_no'] !== null && ctype_digit($out['qmos_no'])
            ? (int) $out['qmos_no']
            : null;

        $out['urutan'] = $out['urutan'] !== null && ctype_digit($out['urutan'])
            ? (int) $out['urutan']
            : ($no !== null && preg_match('#-(\d+)$#', $no, $m) ? (int) $m[1] : null);

        $out['tahun'] = $no !== null && preg_match('#/(\d{4})/#', $no, $m) ? (int) $m[1] : null;

        // barcode dari QMOS; kalau QMOS tidak mengirim kolom barcode, pakai No Mesin
        $out['barcode'] = $out['barcode'] ?? $no;

        return $out;
    }

    /* ---------------------------------------------------------------
     | BACA CSV
     --------------------------------------------------------------- */
    public static function readCsv(string $path): array
    {
        $h = @fopen($path, 'r');
        if (!$h) {
            throw new InvalidArgumentException('File tidak bisa dibaca: ' . $path);
        }

        $first = (string) fgets($h);
        rewind($h);
        $delim = substr_count($first, ';') > substr_count($first, ',') ? ';' : ',';

        $header = null;
        $rows   = [];

        while (($line = fgetcsv($h, 0, $delim, '"', '')) !== false) {
            if ($header === null) {
                $line[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) ($line[0] ?? ''));
                $header  = array_map(fn ($v) => trim((string) $v), $line);
                continue;
            }

            if (count(array_filter($line, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $n      = count($header);
            $rows[] = array_combine($header, array_pad(array_slice($line, 0, $n), $n, ''));
        }

        fclose($h);

        return $rows;
    }

    /* ---------------------------------------------------------------
     | JALANKAN SINKRONISASI
     --------------------------------------------------------------- */
    public static function run(array $rows, bool $prune = false): array
    {
        $firstRow = $rows ? reset($rows) : null;

        if (is_array($firstRow) && !in_array('no_mesin', self::columnsOf($firstRow), true)) {
            throw new InvalidArgumentException('Kolom "No Mesin" tidak ditemukan di data QMOS.');
        }

        return DB::transaction(function () use ($rows, $prune) {
            $started = now()->startOfSecond();

            $stats = [
                'rows'           => 0,
                'types_new'      => 0,
                'units_new'      => 0,
                'units_updated'  => 0,
                'units_restored' => 0,
                'skipped'        => 0,
                'pruned'         => 0,
                'warnings'       => [],
            ];

            $types      = []; // "plant|asset" => MachineType
            $cats       = []; // nama kategori (huruf kecil) => MachineCategory
            $touched    = []; // id jenis mesin yang perlu dihitung ulang
            $seen       = []; // id unit yang sudah diproses di sinkron ini
            $unnumbered = []; // "plant|asset" => ['nama' => ..., 'n' => jumlah baris tanpa No Mesin]

            foreach ($rows as $raw) {
                if (!is_array($raw)) {
                    continue;
                }

                $stats['rows']++;
                $r = self::normalize($raw);

                // belum ada No Mesin di QMOS -> jangan disimpan dulu, tapi dicatat untuk laporan
                if ($r['no_mesin'] === null) {
                    $stats['skipped']++;

                    if ($r['no_asset'] !== null) {
                        $k = $r['plant'] . '|' . $r['no_asset'];
                        $unnumbered[$k] ??= ['asset' => $r['no_asset'], 'nama' => $r['nama_mesin'], 'n' => 0];
                        $unnumbered[$k]['n']++;
                    }
                    continue;
                }

                if ($r['no_asset'] === null) {
                    $stats['skipped']++;
                    $stats['warnings'][] = "{$r['no_mesin']}: No. Asset tidak ada, dilewati.";
                    continue;
                }

                $type = self::syncType($r, $types, $cats, $stats);
                $touched[$type->id] = true;

                self::syncUnit($r, $type, $touched, $seen, $stats);
            }

            foreach ($unnumbered as $u) {
                $nama = $u['nama'] ?: '(tanpa nama)';
                $stats['warnings'][] = "Asset {$u['asset']} {$nama}: {$u['n']} baris belum punya No Mesin di QMOS, belum dimasukkan.";
            }

            if ($prune) {
                $gone = Machine::query()->where(function ($q) use ($started) {
                    $q->whereNull('qmos_synced_at')->orWhere('qmos_synced_at', '<', $started);
                });

                foreach ($gone->pluck('machine_type_id') as $id) {
                    if ($id) {
                        $touched[$id] = true;
                    }
                }

                $stats['pruned'] = (clone $gone)->count();
                $gone->delete(); // soft delete
            }

            self::refreshTypes(array_keys($touched));

            return $stats;
        });
    }

    /** Kategori QMOS -> tabel machine_categories */
    private static function syncCategory(?string $nama, array &$cache): ?MachineCategory
    {
        if ($nama === null) {
            return null;
        }

        $k = mb_strtolower($nama);

        return $cache[$k] ??= MachineCategory::firstOrCreate(['nama' => $nama]);
    }

    /** Jenis mesin = satu No. Asset */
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

        if ($cat = self::syncCategory($r['kategori'], $cats)) {
            $type->machine_category_id = $cat->id;
        }

        // nama dari QMOS selalu menang; kalau QMOS belum mengisi, pakai penanda sementara
        if ($r['nama_mesin'] !== null) {
            $type->nama_alat = $r['nama_mesin'];
        } elseif (blank($type->nama_alat)) {
            $type->nama_alat = "Asset {$r['no_asset']} (nama belum ada di QMOS)";
        }

        // sementara, nilai akhirnya dihitung di refreshTypes()
        if (blank($type->no_kontrol_raw)) {
            $type->no_kontrol_raw = $r['no_mesin'];
        }

        if ($type->isDirty()) {
            $type->save();
        }

        $cache[$key] = $type;

        return $type;
    }

    /** Unit = satu baris QMOS. Zona tidak disentuh. */
    private static function syncUnit(array $r, MachineType $type, array &$touched, array &$seen, array &$stats): void
    {
        // 1) cocokkan lewat No Mesin
        $m = Machine::withTrashed()->where('no_kontrol', $r['no_mesin'])->first();

        // 2) No Mesin tidak ketemu -> mungkin No Mesin-nya diganti di QMOS; cocokkan lewat asset + Urutan asset
        if (!$m && $r['urutan'] !== null) {
            $m = Machine::withTrashed()
                ->where('machine_type_id', $type->id)
                ->where('urutan', $r['urutan'])
                ->whereNotIn('id', array_keys($seen))
                ->first();
        }

        $data = [
            'machine_type_id' => $type->id,
            'no_kontrol'      => $r['no_mesin'],
            'qmos_no'         => $r['qmos_no'],
            'barcode'         => $r['barcode'],
            'urutan'          => $r['urutan'],
            'tahun'           => $r['tahun'],
            'nama_mesin'      => $r['nama_mesin'] ?? $m?->nama_mesin,
        ];

        if (!$m) {
            $new = Machine::create($data + ['qmos_synced_at' => now()]);
            $seen[$new->id] = true;
            $stats['units_new']++;

            return;
        }

        if ($m->machine_type_id && (int) $m->machine_type_id !== (int) $type->id) {
            $touched[$m->machine_type_id] = true; // unit pindah asset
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

    /** Hitung ulang qty & rentang No Mesin tiap jenis */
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