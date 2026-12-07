<?php

namespace App\Support;

/**
 * Mencocokkan Plan dan Act (angka hari, mis. dari intdiv(strtotime, 86400)).
 */
class JadwalMatcher
{
    /**
     * @param int[] $plans     hari Plan (boleh duplikat)
     * @param int[] $acts      hari Act (boleh duplikat)
     * @param int   $maxTelat  Act boleh sampai sekian hari SETELAH Plan
     * @param int   $maxAwal   Act boleh sampai sekian hari SEBELUM Plan
     *
     * @return array{
     *   tepat: int[],            // hari Plan yang Act-nya di hari yang sama
     *   pasangan: array<int, array{0:int,1:int}>,  // [plan, act] selisih != 0
     *   plan_sisa: int[],        // Plan tanpa Act
     *   act_sisa: int[]          // Act tanpa Plan
     * }
     */
    public static function cocokkan(array $plans, array $acts, int $maxTelat = 30, int $maxAwal = 7): array
    {
        $plans = array_values(array_unique(array_map('intval', $plans)));
        $acts = array_values(array_unique(array_map('intval', $acts)));
        sort($plans);
        sort($acts);

        $tepat = [];
        $pasangan = [];

        // 1) Tepat: Plan dan Act di hari yang sama
        $actSet = array_flip($acts);
        $planSisa = [];

        foreach ($plans as $p) {
            if (isset($actSet[$p])) {
                $tepat[] = $p;
                unset($actSet[$p]);
            } else {
                $planSisa[] = $p;
            }
        }

        $actSisa = array_keys($actSet);
        sort($actSisa);

        // 2) Plan yang bergeser: cari Act terdekat dalam jendela
        $plansTanpaAct = [];

        foreach ($planSisa as $p) {
            $terbaik = null;
            $jarak = PHP_INT_MAX;

            foreach ($actSisa as $idx => $a) {
                $d = $a - $p;

                if ($d < -$maxAwal || $d > $maxTelat) {
                    continue;
                }

                // paling dekat; kalau sama jauh, pilih yang telat (lebih wajar)
                if (abs($d) < $jarak || (abs($d) === $jarak && $d > 0)) {
                    $jarak = abs($d);
                    $terbaik = $idx;
                }
            }

            if ($terbaik === null) {
                $plansTanpaAct[] = $p;

                continue;
            }

            $pasangan[] = [$p, $actSisa[$terbaik]];
            unset($actSisa[$terbaik]);
        }

        return [
            'tepat' => $tepat,
            'pasangan' => $pasangan,
            'plan_sisa' => $plansTanpaAct,
            'act_sisa' => array_values($actSisa),
        ];
    }

    /**
     * Ringkasan pergeseran Plan -> Act.
     *
     * @param array $pairs   tiap elemen: item, divisi, plan, act, selisih, lintas_bulan, catatan
     * @param int[] $batas   batas bucket, mis. [3, 7, 14]
     * @param string $satuan label satuan, mis. 'hari'
     * @param int   $maks    jumlah baris daftar yang dikembalikan
     */
    public static function ringkasPergeseran(array $pairs, array $batas, string $satuan = 'hari', int $maks = 10): array
    {
        sort($batas);

        // siapkan bucket: <= b1, b1+1..b2, ..., > terakhir
        $bucket = [];
        $prev = 0;

        foreach ($batas as $b) {
            $bucket[] = [
                'label' => ($prev === 0 ? "1-{$b}" : ($prev + 1) . "-{$b}") . " {$satuan}",
                'min' => $prev + 1,
                'max' => $b,
                'jumlah' => 0,
            ];
            $prev = $b;
        }

        $bucket[] = ['label' => "> {$prev} {$satuan}", 'min' => $prev + 1, 'max' => null, 'jumlah' => 0];

        $telat = 0;
        $awal = 0;
        $totalAbs = 0;

        foreach ($pairs as $p) {
            $d = (int) $p['selisih'];
            $abs = abs($d);
            $totalAbs += $abs;

            $d > 0 ? $telat++ : $awal++;

            foreach ($bucket as &$bk) {
                if ($abs >= $bk['min'] && ($bk['max'] === null || $abs <= $bk['max'])) {
                    $bk['jumlah']++;
                    break;
                }
            }
            unset($bk);
        }

        usort($pairs, fn ($a, $b) => abs($b['selisih']) <=> abs($a['selisih']));

        $n = count($pairs);

        return [
            'total' => $n,
            'terlambat' => $telat,
            'lebih_awal' => $awal,
            'rata_selisih' => $n ? round($totalAbs / $n, 1) : 0,
            'satuan' => $satuan,
            'bucket' => $bucket,
            'daftar' => array_slice($pairs, 0, $maks),
        ];
    }
}