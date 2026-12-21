<?php

namespace App\Services\Excel;

use App\Models\Rrf;
use App\Models\RrfAnalysis;
use App\Services\LaporanMesinService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Excel format "REDUCE PARETO PROBLEM MESIN" & "DOWN TIME MESIN SC2"
 * dengan koordinat sel, merge, header, dan grafik persis seperti template di Google Drive.
 */
class ReduceParetoExportService
{
    private const SHEET_ZONA = [
        '2'     => 'Problem Saidan ',
        '1'     => 'Problem Headrest',
        '3 & 4' => 'Problem Sewing ',
        '5'     => 'Problem Utility',
    ];

    private const URUT_GRAFIK = [
        '3 & 4' => 'Sewing ',
        '2'     => 'Saidan ',
        '1'     => 'Headrest',
        '5'     => 'Utility',
    ];

    public function build(array $l, ?string $zona, ?int $minggu, bool $lengkap = true): Spreadsheet
    {
        $wb = new Spreadsheet();

        $this->sheetTahunan($wb->getActiveSheet(), $l['tahunan'], $zona);

        foreach (self::SHEET_ZONA as $kode => $judul) {
            $kode = (string) $kode;
            if ($zona !== null && $zona !== $kode) {
                continue;
            }
            $zDetail = $l['zonaDetail'][$kode] ?? null;
            if ($zDetail === null && $kode === '3 & 4') {
                $z3 = $l['zonaDetail']['3'] ?? null;
                $z4 = $l['zonaDetail']['4'] ?? null;
                if ($z3 || $z4) {
                    $hari = $l['periode']['hari'];
                    $targetGab = null;
                    if (($z3['target'] ?? null) !== null || ($z4['target'] ?? null) !== null) {
                        $targetGab = array_map(
                            fn ($i) => ($z3['target'][$i] ?? 0) + ($z4['target'][$i] ?? 0),
                            range(0, $hari - 1)
                        );
                    }
                    $zDetail = [
                        'zona'      => '3 & 4',
                        'divisi'    => 'Sewing',
                        'label'     => 'Zona 3 & 4 - Sewing',
                        'frekuensi' => ($z3['frekuensi'] ?? 0) + ($z4['frekuensi'] ?? 0),
                        'harian'    => array_merge($z3['harian'] ?? [], $z4['harian'] ?? []),
                        'problem'   => array_merge($z3['problem'] ?? [], $z4['problem'] ?? []),
                        'target'    => $targetGab,
                    ];
                }
            }
            if ($zDetail !== null) {
                $this->sheetZona($wb->createSheet(), $judul, $zDetail, $l, $minggu);
            }
        }

        if ($lengkap) {
            $this->sheetListProblem($wb->createSheet(), $l);
            $this->sheetGrafik($wb->createSheet(), $l, $zona, $minggu);
        }

        $this->sheetReportPenanganan($wb->createSheet(), $l);

        $wb->setActiveSheetIndex(0);

        return $wb;
    }

    /**
     * Sheet "Down Time Mesin SC2" (persis template Drive: ① Tahun lalu vs ini, ② Per zona, ③ Activity Perbaikan).
     */
    public function sheetTahunan(Worksheet $ws, array $t, ?string $zona): void
    {
        $ws->setTitle('Down Time Mesin SC2');

        $ini  = $t['tahun'];
        $lalu = $ini - 1;
        $tahunMap = collect($t['tahunList'] ?? [])->keyBy('tahun');
        $dIni  = $tahunMap->get($ini, ['menit' => array_fill(0, 12, 0), 'target' => null]);
        $dLalu = $tahunMap->get($lalu, ['menit' => array_fill(0, 12, 0), 'target' => null]);
        $b = [
            'ini'        => $dIni['menit'] ?? array_fill(0, 12, 0),
            'lalu'       => $dLalu['menit'] ?? array_fill(0, 12, 0),
            'target'     => $dIni['target'] ?? null,
            'targetLalu' => $dLalu['target'] ?? null,
        ];

        $ws->mergeCells('G2:AF4');
        $ws->setCellValue('G2', 'GRAFIK PARETO PROBLEM MESIN SC-2');
        $ws->getStyle('G2')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 16],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $ws->mergeCells('B6:E6');
        $ws->setCellValue('B6', 'PT. FUJI SEAT INDONESIA');
        $ws->getStyle('B6')->getFont()->setBold(true);

        $ws->mergeCells('G6:AF6');
        $ws->setCellValue('G6', "PERIODE BULAN JANUARI ~ DESEMBER {$ini}" . ($zona ? " | Zona {$zona}" : ''));
        $ws->getStyle('G6')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 11],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        // Kotak persetujuan kanan atas: AU3:BF8
        foreach ([['AU', 'AX', 'DIKETAHUI', 'DGM'], ['AY', 'BB', 'DIPERIKSA', 'MGR'], ['BC', 'BF', 'DIBUAT', 'Spv']] as [$c1, $c2, $lbl, $jab]) {
            $ws->mergeCells("{$c1}3:{$c2}3");
            $ws->setCellValue("{$c1}3", $lbl);
            $ws->mergeCells("{$c1}4:{$c2}6");
            $ws->mergeCells("{$c1}7:{$c2}7");
            $ws->setCellValue("{$c1}7", $jab);
        }
        $ws->mergeCells('AU8:BF8');
        $ws->setCellValue('AU8', 'Dibuat : ' . Carbon::now('Asia/Jakarta')->format('d - m - Y'));
        $ws->getStyle('AU3:BF8')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        // ① Pareto Downtime Mesin SC2 Tahun Lalu vs Tahun Ini
        $ws->setCellValue('B9', "① Pareto Downtime Mesin SC2 {$lalu} Vs {$ini}");
        $ws->getStyle('B9')->getFont()->setBold(true)->setSize(12);

        $ws->mergeCells('B21:E21');
        $ws->mergeCells('F21:G21');
        $ws->setCellValue('F21', 'NO');
        $ws->mergeCells('H21:R21');
        $ws->setCellValue('H21', 'Tahun ');
        foreach (MtcExcelHelper::BLN as $i => $bln) {
            $col = Coordinate::stringFromColumnIndex(19 + $i); // S=19 .. AD=30
            $ws->setCellValue("{$col}21", $bln);
        }
        $ws->mergeCells('AE21:AG21');
        $ws->setCellValue('AE21', 'Total ');
        MtcExcelHelper::headerStyle($ws, 'B21:AG21');

        $ws->mergeCells('B22:E25');
        $ws->setCellValue('B22', 'PROBLEM MESIN');
        $ws->getStyle('B22')->applyFromArray([
            'font'      => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        $rows1 = [
            [22, '1', "Tahun {$lalu}", $b['lalu']],
            [23, '2', "Tahun {$ini}", $b['ini']],
        ];
        if ($b['target'] !== null) {
            $rows1[] = [24, '', 'TARGET ', $b['target']];
        }
        if ($b['targetLalu'] !== null) {
            $rows1[] = [25, '', "TARGET {$lalu}", $b['targetLalu']];
        }

        foreach ($rows1 as [$r, $no, $label, $vals]) {
            $ws->mergeCells("F{$r}:G{$r}");
            $ws->setCellValue("F{$r}", $no);
            $ws->mergeCells("H{$r}:R{$r}");
            $ws->setCellValue("H{$r}", $label);
            foreach ($vals as $i => $v) {
                $col = Coordinate::stringFromColumnIndex(19 + $i);
                $ws->setCellValue("{$col}{$r}", $v);
            }
            $ws->mergeCells("AE{$r}:AG{$r}");
            $ws->setCellValue("AE{$r}", "=SUM(S{$r}:AD{$r})");
        }
        $lastR1 = 21 + count($rows1);
        MtcExcelHelper::borderTipis($ws, "B21:AG{$lastR1}");
        $ws->getStyle("S22:AG{$lastR1}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $batang1 = [
            [MtcExcelHelper::sel(8, 22), MtcExcelHelper::rentang(19, 22, 30, 22), '94A3B8'],
            [MtcExcelHelper::sel(8, 23), MtcExcelHelper::rentang(19, 23, 30, 23), '2563EB'],
        ];
        $garis1 = [];
        if ($b['target'] !== null) {
            $garis1[] = [MtcExcelHelper::sel(8, 24), MtcExcelHelper::rentang(19, 24, 30, 24), 'F59E0B'];
        }
        if ($b['targetLalu'] !== null) {
            $garis1[] = [MtcExcelHelper::sel(8, 25), MtcExcelHelper::rentang(19, 25, 30, 25), '64748B'];
        }
        MtcExcelHelper::grafik($ws, 'grafikTahunan', "Downtime Mesin {$lalu} vs {$ini} (menit)", MtcExcelHelper::rentang(19, 21, 30, 21), 12, $batang1, $garis1, 'B11', 'AG20');

        // ② Pareto Downtime Setiap Zona
        $ws->setCellValue('B27', "② Pareto Downtime Setiap Zona {$ini}");
        $ws->getStyle('B27')->getFont()->setBold(true)->setSize(12);

        $ws->mergeCells('B39:E39');
        $ws->mergeCells('F39:G39');
        $ws->setCellValue('F39', 'NO');
        $ws->mergeCells('H39:R39');
        $ws->setCellValue('H39', 'Tahun ');
        foreach (MtcExcelHelper::BLN as $i => $bln) {
            $col = Coordinate::stringFromColumnIndex(19 + $i);
            $ws->setCellValue("{$col}39", $bln);
        }
        $ws->mergeCells('AE39:AG39');
        $ws->setCellValue('AE39', 'Total ');
        MtcExcelHelper::headerStyle($ws, 'B39:AG39');

        $zonaCount = count($t['zona']);
        $zonaTarget = collect($t['zona'])->first(fn ($z) => !empty($z['target']))['target'] ?? null;
        $endZonaRow = 39 + $zonaCount + ($zonaTarget !== null ? 1 : 0);
        if ($endZonaRow >= 40) {
            $ws->mergeCells("B40:E{$endZonaRow}");
            $ws->setCellValue('B40', 'REPORT PROBLEM MESIN');
            $ws->getStyle('B40')->applyFromArray([
                'font'      => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
        }

        $batang2 = [];
        foreach ($t['zona'] as $i => $z) {
            $r = 40 + $i;
            $ws->mergeCells("F{$r}:G{$r}");
            $ws->setCellValue("F{$r}", $i + 1);
            $ws->mergeCells("H{$r}:R{$r}");
            $ws->setCellValue("H{$r}", "Zona {$z['zona']} ({$z['divisi']})");
            foreach ($z['menit'] as $mIdx => $v) {
                $col = Coordinate::stringFromColumnIndex(19 + $mIdx);
                $ws->setCellValue("{$col}{$r}", $v);
            }
            $ws->mergeCells("AE{$r}:AG{$r}");
            $ws->setCellValue("AE{$r}", "=SUM(S{$r}:AD{$r})");
            $batang2[] = [MtcExcelHelper::sel(8, $r), MtcExcelHelper::rentang(19, $r, 30, $r), MtcExcelHelper::WARNA[$i % count(MtcExcelHelper::WARNA)]];
        }

        $garis2 = [];
        if ($zonaTarget !== null) {
            $r = 40 + $zonaCount;
            $ws->mergeCells("F{$r}:G{$r}");
            $ws->mergeCells("H{$r}:R{$r}");
            $ws->setCellValue("H{$r}", 'TARGET ');
            foreach ($zonaTarget as $mIdx => $v) {
                $col = Coordinate::stringFromColumnIndex(19 + $mIdx);
                $ws->setCellValue("{$col}{$r}", $v);
            }
            $ws->mergeCells("AE{$r}:AG{$r}");
            $ws->setCellValue("AE{$r}", "=SUM(S{$r}:AD{$r})");
            $garis2[] = [MtcExcelHelper::sel(8, $r), MtcExcelHelper::rentang(19, $r, 30, $r), 'F59E0B'];
        }
        MtcExcelHelper::borderTipis($ws, "B39:AG{$endZonaRow}");
        $ws->getStyle("S40:AG{$endZonaRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        MtcExcelHelper::grafik($ws, 'grafikZona', "Downtime per Zona {$ini} (menit)", MtcExcelHelper::rentang(19, 39, 30, 39), 12, $batang2, $garis2, 'B29', 'AG38');

        // ③ ACTIVITY PERBAIKAN MESIN
        $ws->setCellValue('B46', "③ACTIVITY PERBAIKAN MESIN {$ini}");
        $ws->getStyle('B46')->getFont()->setBold(true)->setSize(12);
        $ws->setCellValue('B48', 'Kaizen Effisiensi / Kualitas / Project');
        $ws->getStyle('B48')->getFont()->setItalic(true);

        $colsAct = [
            ['B', 'C', 'NO'],
            ['D', 'J', 'Downtime'],
            ['K', 'N', 'Bulan '],
            ['O', 'S', 'Problem'],
            ['T', 'V', 'Cause '],
            ['W', 'X', 'Foto '],
            ['Y', 'AC', 'Countermeasure '],
            ['AD', 'AG', 'Ket.'],
        ];
        foreach ($colsAct as [$c1, $c2, $lbl]) {
            $ws->mergeCells("{$c1}50:{$c2}51");
            $ws->setCellValue("{$c1}50", $lbl);
        }
        MtcExcelHelper::headerStyle($ws, 'B50:AG51');

        $r = 52;
        if (empty($t['activity'])) {
            $ws->mergeCells("B{$r}:AG" . ($r + 2));
            $ws->setCellValue("B{$r}", 'Belum ada data RRF terverifikasi pada tahun ini.');
            MtcExcelHelper::borderTipis($ws, "B{$r}:AG" . ($r + 2));
        } else {
            foreach ($t['activity'] as $i => $a) {
                $rEnd = $r + 6;
                foreach ([
                    ['B', 'C', $i + 1],
                    ['D', 'J', $a['menit'] . ' menit'],
                    ['K', 'N', MtcExcelHelper::BULAN[$a['bulan'] - 1] . ' ' . $ini],
                    ['O', 'S', $a['problem']],
                    ['T', 'V', $a['cause']],
                    ['W', 'X', null],
                    ['Y', 'AC', $a['counter_measure']],
                    ['AD', 'AG', $a['rrf_no']],
                ] as [$c1, $c2, $val]) {
                    $ws->mergeCells("{$c1}{$r}:{$c2}{$rEnd}");
                    if ($val !== null) {
                        $ws->setCellValue("{$c1}{$r}", MtcExcelHelper::aman($val));
                    }
                }
                if (!empty($a['foto'])) {
                    $relPath = preg_replace('#^/storage/#', '', (string) $a['foto']);
                    MtcExcelHelper::foto($ws, Storage::disk('public')->path($relPath), "W{$r}", 4, 85);
                }
                MtcExcelHelper::borderTipis($ws, "B{$r}:AG{$rEnd}");
                $ws->getStyle("B{$r}:AG{$rEnd}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
                $r = $rEnd + 1;
            }
        }

        // Lebar kolom proporsional agar mirip template
        for ($c = 1; $c <= 33; $c++) {
            $colStr = Coordinate::stringFromColumnIndex($c);
            $w = match (true) {
                $c === 1 => 3,
                $c >= 19 && $c <= 30 => 7.5,
                $c >= 31 && $c <= 33 => 4.5,
                default => 5.5,
            };
            $ws->getColumnDimension($colStr)->setWidth($w);
        }
    }

    /**
     * Sheet "Problem <Zona>" (persis template Drive: E=NO, G:Q=LINE, R:AV=1..31, AW:AY=Total).
     */
    private function sheetZona(Worksheet $ws, string $judul, array $z, array $l, ?int $minggu): void
    {
        $p    = $l['periode'];
        $hari = $p['hari'];
        $blnNama = strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]);

        $ws->setTitle($judul);

        $ws->mergeCells('F1:AI4');
        $ws->setCellValue('F1', 'GRAFIK PARETO PROBLEM MESIN ' . strtoupper($z['divisi']));
        $ws->getStyle('F1')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 15],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $ws->mergeCells('A5:E6');
        $ws->setCellValue('A5', 'PT. FUJI SEAT INDONESIA');
        $ws->getStyle('A5')->getFont()->setBold(true);

        $ws->mergeCells('F5:AI6');
        $ws->setCellValue('F5', "BULAN {$blnNama} {$p['tahun']}" . ($minggu ? " - WEEK {$minggu}" : ''));
        $ws->getStyle('F5')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 11],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Approval box AJ1:AY6
        foreach ([['AJ', 'AM', 'DIKETAHUI', 'PH'], ['AN', 'AQ', 'DIKETAHUI', 'DGM'], ['AR', 'AU', 'DIPERIKSA', 'Spv'], ['AV', 'AY', 'DIBUAT', 'GL']] as [$c1, $c2, $lbl, $jab]) {
            $ws->mergeCells("{$c1}1:{$c2}1");
            $ws->setCellValue("{$c1}1", $lbl);
            $ws->mergeCells("{$c1}2:{$c2}4");
            $ws->mergeCells("{$c1}5:{$c2}5");
            $ws->setCellValue("{$c1}5", $jab);
        }
        $ws->mergeCells('AJ6:AY6');
        $ws->setCellValue('AJ6', 'Dibuat : ' . Carbon::now('Asia/Jakarta')->format('d - m - Y'));
        $ws->getStyle('AJ1:AY6')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 8],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        // 1. DAILY PROBLEM MESIN
        $ws->setCellValue('A8', '1.DAILY PROBLEM MESIN ' . strtoupper($z['divisi']));
        $ws->getStyle('A8')->getFont()->setBold(true)->setSize(11);

        if ($z['frekuensi'] === 0) {
            $ws->setCellValue('A10', 'Belum ada data RRF terverifikasi pada periode ini.');
            return;
        }

        $kHari1 = 18; // R
        $kHariN = 17 + $hari;
        $hHariN = Coordinate::stringFromColumnIndex($kHariN);

        $ws->mergeCells('E20:F21');
        $ws->setCellValue('E20', 'NO');
        $ws->mergeCells('G20:Q21');
        $ws->setCellValue('G20', 'LINE ');
        $ws->mergeCells('R20:AV20');
        $ws->setCellValue('R20', "Bulan : {$blnNama} {$p['tahun']}");
        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(17 + $d);
            $ws->setCellValue("{$col}21", $d);
        }
        $ws->mergeCells('AW20:AY21');
        $ws->setCellValue('AW20', 'Total ');
        MtcExcelHelper::headerStyle($ws, 'E20:AY21');

        $r = 22;
        $awalData = $r;
        foreach ($z['harian'] as $i => $b) {
            $ws->mergeCells("E{$r}:F{$r}");
            $ws->setCellValue("E{$r}", $i + 1);
            $ws->mergeCells("G{$r}:Q{$r}");
            $ws->setCellValue("G{$r}", $b['line']);
            foreach ($b['hari'] as $dIdx => $val) {
                if ($val > 0) {
                    $col = Coordinate::stringFromColumnIndex($kHari1 + $dIdx);
                    $ws->setCellValue("{$col}{$r}", $val);
                }
            }
            $ws->mergeCells("AW{$r}:AY{$r}");
            $ws->setCellValue("AW{$r}", "=SUM(R{$r}:AV{$r})");
            $r++;
        }
        $akhirData = $r - 1;
        if ($akhirData >= $awalData) {
            $ws->mergeCells("A{$awalData}:D{$akhirData}");
            $ws->setCellValue("A{$awalData}", 'PROBLEM MESIN');
            $ws->getStyle("A{$awalData}")->applyFromArray([
                'font'      => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
        }

        $barisTarget = null;
        if ($z['target'] !== null) {
            $barisTarget = $r;
            $ws->mergeCells("G{$r}:Q{$r}");
            $ws->setCellValue("G{$r}", 'TARGET REPAIR');
            foreach ($z['target'] as $dIdx => $val) {
                $col = Coordinate::stringFromColumnIndex($kHari1 + $dIdx);
                $ws->setCellValue("{$col}{$r}", $val);
            }
            $ws->mergeCells("AW{$r}:AY{$r}");
            $ws->setCellValue("AW{$r}", "=SUM(R{$r}:AV{$r})");
            $ws->getStyle("E{$r}:AY{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF92400E']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF3C7']],
            ]);
            $r++;
        }

        $barisTotal = $r;
        $ws->mergeCells("G{$r}:Q{$r}");
        $ws->setCellValue("G{$r}", 'TOTAL');
        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(17 + $d);
            $ws->setCellValue("{$col}{$r}", "=SUM({$col}{$awalData}:{$col}{$akhirData})");
        }
        $ws->mergeCells("AW{$r}:AY{$r}");
        $ws->setCellValue("AW{$r}", "=SUM(AW{$awalData}:AW{$akhirData})");
        $ws->getStyle("E{$r}:AY{$r}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
        ]);
        MtcExcelHelper::borderTipis($ws, "A{$awalData}:AY{$barisTotal}");
        $ws->getStyle("R{$awalData}:AY{$barisTotal}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $batang1 = [[MtcExcelHelper::sel(7, $barisTotal), MtcExcelHelper::rentang($kHari1, $barisTotal, $kHariN, $barisTotal), '2563EB']];
        $garis1  = $barisTarget ? [[MtcExcelHelper::sel(7, $barisTarget), MtcExcelHelper::rentang($kHari1, $barisTarget, $kHariN, $barisTarget), 'F59E0B']] : [];
        MtcExcelHelper::grafik($ws, 'harian' . md5($judul), 'Downtime harian ' . $z['divisi'] . ' (menit)', MtcExcelHelper::rentang($kHari1, 21, $kHariN, 21), $hari, $batang1, $garis1, 'A10', 'AY19', false, true);

        // 2. MODEL PROBLEM MESIN
        $r += 2;
        $ws->setCellValue("A{$r}", '2.MODEL PROBLEM MESIN ' . strtoupper($z['divisi']));
        $ws->getStyle("A{$r}")->getFont()->setBold(true)->setSize(11);

        $grafik2Start = $r + 1;
        $kepala2 = $r + 12;

        $ws->mergeCells("E{$kepala2}:F" . ($kepala2 + 1));
        $ws->setCellValue("E{$kepala2}", 'NO');
        $ws->mergeCells("G{$kepala2}:Q" . ($kepala2 + 1));
        $ws->setCellValue("G{$kepala2}", 'LINE ');
        $ws->mergeCells("R{$kepala2}:AV{$kepala2}");
        $ws->setCellValue("R{$kepala2}", "Bulan : {$blnNama} {$p['tahun']}");
        $rowHari2 = $kepala2 + 1;
        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(17 + $d);
            $ws->setCellValue("{$col}{$rowHari2}", $d);
        }
        $ws->mergeCells("AW{$kepala2}:AY{$rowHari2}");
        $ws->setCellValue("AW{$kepala2}", 'Total ');
        MtcExcelHelper::headerStyle($ws, "E{$kepala2}:AY{$rowHari2}");

        $r = $rowHari2 + 1;
        $awal2 = $r;
        $batang2 = [];
        foreach ($z['problem'] as $i => $b) {
            $ws->mergeCells("E{$r}:F{$r}");
            $ws->setCellValue("E{$r}", $i + 1);
            $ws->mergeCells("G{$r}:Q{$r}");
            $ws->setCellValue("G{$r}", $b['problem']);
            foreach ($b['hari'] as $dIdx => $val) {
                if ($val > 0) {
                    $col = Coordinate::stringFromColumnIndex($kHari1 + $dIdx);
                    $ws->setCellValue("{$col}{$r}", $val);
                }
            }
            $ws->mergeCells("AW{$r}:AY{$r}");
            $ws->setCellValue("AW{$r}", "=SUM(R{$r}:AV{$r})");
            if ($i < 8) {
                $batang2[] = [MtcExcelHelper::sel(7, $r), MtcExcelHelper::rentang($kHari1, $r, $kHariN, $r), MtcExcelHelper::WARNA[$i % count(MtcExcelHelper::WARNA)]];
            }
            $r++;
        }
        $akhir2 = $r - 1;
        if ($akhir2 >= $awal2) {
            $ws->mergeCells("A{$awal2}:D{$akhir2}");
            $ws->setCellValue("A{$awal2}", 'REPORT PROBLEM MESIN');
            $ws->getStyle("A{$awal2}")->applyFromArray([
                'font'      => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            ]);
        }

        $total2 = $r;
        $ws->mergeCells("G{$r}:Q{$r}");
        $ws->setCellValue("G{$r}", 'TOTAL');
        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(17 + $d);
            $ws->setCellValue("{$col}{$r}", "=SUM({$col}{$awal2}:{$col}{$akhir2})");
        }
        $ws->mergeCells("AW{$r}:AY{$r}");
        $ws->setCellValue("AW{$r}", "=SUM(AW{$awal2}:AW{$akhir2})");
        $ws->getStyle("E{$r}:AY{$r}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
        ]);
        MtcExcelHelper::borderTipis($ws, "A{$awal2}:AY{$total2}");
        $ws->getStyle("R{$awal2}:AY{$total2}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        MtcExcelHelper::grafik($ws, 'problem' . md5($judul), 'Model problem ' . $z['divisi'] . ' per hari (menit)', MtcExcelHelper::rentang($kHari1, $rowHari2, $kHariN, $rowHari2), $hari, $batang2, [], "A{$grafik2Start}", 'AY' . ($grafik2Start + 9), true, true);

        // 3. ACTIVITY PERBAIKAN MESIN
        $r += 2;
        $ws->setCellValue("A{$r}", '3.ACTIVITY PERBAIKAN MESIN ' . strtoupper($z['divisi']));
        $ws->getStyle("A{$r}")->getFont()->setBold(true)->setSize(11);
        $r += 2;
        $ws->setCellValue("A{$r}", 'Kaizen Effisiensi / Kualitas / Project');
        $ws->getStyle("A{$r}")->getFont()->setItalic(true);
        $r += 2;

        $hdrAct = [
            ['A', 'B', 'NO'],
            ['C', 'G', 'LINE'],
            ['H', 'M', 'MODEL'],
            ['N', 'V', 'PROBLEM'],
            ['W', 'AD', 'CAUSE'],
            ['AE', 'AI', 'FOTO'],
            ['AJ', 'AU', 'COUNTERMEASURE'],
            ['AV', 'AY', 'PIC'],
        ];
        foreach ($hdrAct as [$c1, $c2, $lbl]) {
            $ws->mergeCells("{$c1}{$r}:{$c2}" . ($r + 1));
            $ws->setCellValue("{$c1}{$r}", $lbl);
        }
        MtcExcelHelper::headerStyle($ws, "A{$r}:AY" . ($r + 1));
        $r += 2;

        $zonaKode = (string) $z['zona'];
        $zonaKodeList = $zonaKode === '3 & 4' ? ['3', '4', '3 & 4'] : [$zonaKode];
        $itemsZona = collect($l['listProblem'])->filter(fn ($it) => in_array((string) ($it['zona'] ?? ''), $zonaKodeList, true))->take(5)->values();
        if ($itemsZona->isEmpty()) {
            $ws->mergeCells("A{$r}:AY" . ($r + 2));
            $ws->setCellValue("A{$r}", 'Belum ada data analisa perbaikan pada periode ini.');
            MtcExcelHelper::borderTipis($ws, "A{$r}:AY" . ($r + 2));
        } else {
            foreach ($itemsZona as $idx => $it) {
                $rEnd = $r + 6;
                foreach ([
                    ['A', 'B', $idx + 1],
                    ['C', 'G', $it['line']],
                    ['H', 'M', $it['model']],
                    ['N', 'V', $it['problem']],
                    ['W', 'AD', $it['root_cause']],
                    ['AE', 'AI', null],
                    ['AJ', 'AU', $it['counter_measure']],
                    ['AV', 'AY', $it['pic']],
                ] as [$c1, $c2, $val]) {
                    $ws->mergeCells("{$c1}{$r}:{$c2}{$rEnd}");
                    if ($val !== null) {
                        $ws->setCellValue("{$c1}{$r}", MtcExcelHelper::aman($val));
                    }
                }
                $f = collect($it['photos'] ?? [])->first();
                if ($f) {
                    MtcExcelHelper::foto($ws, Storage::disk('public')->path($f['path']), "AE{$r}", 4, 80);
                }
                MtcExcelHelper::borderTipis($ws, "A{$r}:AY{$rEnd}");
                $ws->getStyle("A{$r}:AY{$rEnd}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
                $r = $rEnd + 1;
            }
        }

        // Lebar kolom A..AY
        for ($c = 1; $c <= 51; $c++) {
            $colStr = Coordinate::stringFromColumnIndex($c);
            $w = match (true) {
                $c >= 18 && $c <= 48 => 3.6,
                $c >= 49 => 3.6,
                default => 3.2,
            };
            $ws->getColumnDimension($colStr)->setWidth($w);
        }
    }

    /**
     * Sheet "LIST PROBLEM INTERNAL" (persis template Drive: header R3:R4, 9 baris per item mulai R5).
     */
    private function sheetListProblem(Worksheet $ws, array $l): void
    {
        $ws->setTitle('LIST PROBLEM INTERNAL');

        $ws->setCellValue('B2', 'LIST PROBLEM MESIN');
        $ws->getStyle('B2')->getFont()->setBold(true)->setSize(13);

        $headers = [
            ['B3:B4', 'NO'], ['C3:C4', 'Tanggal'], ['D3:D4', 'PIC'], ['E3:E4', 'Part Name'],
            ['F3:F4', 'Model'], ['G3:G4', 'SHIFT'], ['H3:K4', 'PROBLEM & Foto'], ['L3:L4', 'Divisi'],
            ['M3:M4', 'Baru/ Berulang'], ['N3:N4', 'FAKTOR (Internal/Eksternal)'], ['O3:O4', '4M + 1 E'],
            ['P3:P4', 'Kategori'], ['Q3:Q4', 'PIC Follow up'],
            ['R3:T3', 'Temporary action'],
            ['U3:U4', 'TEMPORARY ACTION'], ['V3:V4', 'SCOPE 4M'],
            ['W3:AD4', 'Ilustration/Foto/Analisa Masalah'],
            ['AF3:AF4', 'Couse '], ['AG3:AQ4', 'Why Analyst'], ['AR3:BC4', 'Counter Measure '],
            ['BD3:BH4', 'Bisakah Terulang Lagi'], ['BI3:DQ4', 'MONITORING '],
        ];
        foreach ($headers as [$rng, $lbl]) {
            $ws->mergeCells($rng);
            $topLeft = explode(':', $rng)[0];
            $ws->setCellValue($topLeft, $lbl);
        }
        $ws->setCellValue('R4', 'Prod');
        $ws->setCellValue('S4', 'QC');
        $ws->setCellValue('T4', 'PPIC');
        MtcExcelHelper::headerStyle($ws, 'B3:DQ4');

        $r = 5;
        foreach ($l['listProblem'] as $a) {
            $rEnd = $r + 8;
            foreach ([
                ['B', 'B', $a['no']],
                ['C', 'C', $a['tanggal']],
                ['D', 'D', $a['pic']],
                ['E', 'E', $a['line']],
                ['F', 'F', $a['model']],
                ['G', 'G', $a['shift']],
                ['H', 'K', $a['problem']],
                ['L', 'L', $a['divisi']],
                ['M', 'M', $a['jenis_problem']],
                ['N', 'N', $a['faktor']],
                ['O', 'O', $a['kategori_4m']],
                ['P', 'P', $a['hasil']],
                ['Q', 'Q', $a['pic_followup']],
                ['U', 'U', $a['temporary_action']],
            ] as [$c1, $c2, $val]) {
                $ws->mergeCells("{$c1}{$r}:{$c2}{$rEnd}");
                $ws->setCellValue("{$c1}{$r}", MtcExcelHelper::aman($val));
            }

            // Scope 4M
            $ws->mergeCells("V{$r}:V" . ($r + 3));
            $ws->setCellValue("V{$r}", 'MAN');
            $ws->mergeCells('V' . ($r + 4) . ":V{$rEnd}");
            $ws->setCellValue('V' . ($r + 4), 'MACHINE');

            // Cause
            $ws->mergeCells("AF{$r}:AF{$rEnd}");
            $ws->setCellValue("AF{$r}", MtcExcelHelper::aman($a['root_cause']));

            // Why 1..5
            for ($w = 1; $w <= 5; $w++) {
                $rw = $r + $w - 1;
                $ws->mergeCells("AG{$rw}:AH{$rw}");
                $ws->setCellValue("AG{$rw}", "Why {$w}");
                $ws->mergeCells("AI{$rw}:AQ{$rw}");
                $ws->setCellValue("AI{$rw}", MtcExcelHelper::aman($a["why_{$w}"] ?? ''));
            }

            // Counter Measure
            $ws->mergeCells("AR{$r}:BC{$rEnd}");
            $ws->setCellValue("AR{$r}", MtcExcelHelper::aman($a['counter_measure']));

            // Bisakah Terulang Lagi
            $ws->mergeCells("BD{$r}:BH{$rEnd}");
            $ws->setCellValue("BD{$r}", MtcExcelHelper::aman($a['target_selesai'] ? "Target: {$a['target_selesai']}" : ''));

            // Monitoring tanggal 1..31 di BI..DQ
            for ($d = 1; $d <= 31; $d++) {
                $cIdx = 61 + ($d - 1) * 2; // BI = 61
                $c1 = Coordinate::stringFromColumnIndex($cIdx);
                $c2 = Coordinate::stringFromColumnIndex($cIdx + 1);
                $ws->mergeCells("{$c1}{$r}:{$c2}{$r}");
                $ws->setCellValue("{$c1}{$r}", $d);
            }

            // Foto before/after di W:AD
            foreach (['before' => 'W', 'after' => 'AA'] as $tipe => $kol) {
                $f = collect($a['photos'] ?? [])->firstWhere('tipe', $tipe);
                if ($f) {
                    MtcExcelHelper::foto($ws, Storage::disk('public')->path($f['path']), "{$kol}{$r}", 4, 85);
                }
            }

            MtcExcelHelper::borderTipis($ws, "B{$r}:DQ{$rEnd}");
            $ws->getStyle("B{$r}:DQ{$rEnd}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
            $r = $rEnd + 1;
        }

        $ws->freezePane('B5');
    }

    /**
     * Sheet "GRAFIK" (persis template Drive: DOWN TIME di B2:J8, FREQUENSI di B10:J16,
     * SPAREPART YANG DI PAKAI di B18:Y30, grafik di B32:K43).
     */
    private function sheetGrafik(Worksheet $ws, array $l, ?string $zona, ?int $minggu): void
    {
        $p = $l['periode'];
        $t = $l['tahunan'];

        $ws->setTitle('GRAFIK');

        $bulanIdx = range(max(0, $p['bulan'] - 3), $p['bulan'] - 1);
        while (count($bulanIdx) < 3) {
            array_unshift($bulanIdx, max(0, $bulanIdx[0] - 1));
        }

        $zonaMap   = collect($t['zona'])->keyBy('zona');
        $mingguMap = collect($l['mingguan'])->keyBy('zona');

        $blocks = [
            ['DOWN TIME', 'menit', 2, 'LINE STOP MESIN SURYA CIPTA 2 (menit)', 'grafikLineStop', 'B32', 'J44'],
            ['FREQUENSI', 'frekuensi', 10, 'FREKUENSI LINE STOP MESIN SURYA CIPTA 2 (kali)', 'grafikLineStopFrek', 'L32', 'T44'],
        ];

        foreach ($blocks as [$judul, $kunci, $topRow, $judulGrafik, $idGrafik, $kiri, $kanan]) {
            $ws->mergeCells("B{$topRow}:B" . ($topRow + 1));
            $ws->setCellValue("B{$topRow}", $judul);

            foreach ($bulanIdx as $idx => $m) {
                $col = Coordinate::stringFromColumnIndex(3 + $idx); // C, D, E
                $ws->setCellValue("{$col}{$topRow}", MtcExcelHelper::BLN[$m] . '/' . substr((string) $p['tahun'], -2));
            }
            $ws->mergeCells("F{$topRow}:J{$topRow}");
            $ws->setCellValue("F{$topRow}", strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]) . ' ' . $p['tahun']);

            $subRow = $topRow + 1;
            for ($w = 1; $w <= 5; $w++) {
                $col = Coordinate::stringFromColumnIndex(5 + $w); // F..J
                $ws->setCellValue("{$col}{$subRow}", "W{$w}");
            }
            MtcExcelHelper::headerStyle($ws, "B{$topRow}:J{$subRow}");

            $r = $topRow + 2;
            $batang = [];
            $i = 0;
            foreach (self::URUT_GRAFIK as $kode => $nama) {
                $kode = (string) $kode;
                $kodes = ($kode === '3 & 4' && !$zonaMap->has('3 & 4')) ? ['3', '4'] : [$kode];
                $ws->setCellValue("B{$r}", $nama);

                foreach ($bulanIdx as $idx => $m) {
                    $col = Coordinate::stringFromColumnIndex(3 + $idx);
                    $val = 0;
                    foreach ($kodes as $kd) {
                        if ($zona === null || $zona === $kd) {
                            $val += (int) data_get($zonaMap->get($kd), "{$kunci}.{$m}", 0);
                        }
                    }
                    $ws->setCellValue("{$col}{$r}", $val);
                }
                for ($wIdx = 0; $wIdx < 5; $wIdx++) {
                    $col = Coordinate::stringFromColumnIndex(6 + $wIdx);
                    $val = 0;
                    foreach ($kodes as $kd) {
                        $val += (int) data_get($mingguMap->get($kd), "{$kunci}.{$wIdx}", 0);
                    }
                    $ws->setCellValue("{$col}{$r}", $val);
                }
                $batang[] = [MtcExcelHelper::sel(2, $r), MtcExcelHelper::rentang(3, $r, 10, $r), MtcExcelHelper::WARNA[$i % count(MtcExcelHelper::WARNA)]];
                $r++;
                $i++;
            }

            // Baris Akumulasi
            $ws->setCellValue("B{$r}", 'Akumulasi');
            $awalDiv = $topRow + 2;
            $akhirDiv = $r - 1;
            for ($c = 3; $c <= 10; $c++) {
                $h = Coordinate::stringFromColumnIndex($c);
                $sum = "SUM({$h}{$awalDiv}:{$h}{$akhirDiv})";
                $ws->setCellValue("{$h}{$r}", $c >= 7 ? "={$sum}+" . Coordinate::stringFromColumnIndex($c - 1) . $r : "={$sum}");
            }
            $ws->getStyle("B{$r}:J{$r}")->applyFromArray([
                'font' => ['bold' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
            ]);
            MtcExcelHelper::borderTipis($ws, "B{$topRow}:J{$r}");
            $ws->getStyle("C{$awalDiv}:J{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $garis = [[MtcExcelHelper::sel(2, $r), MtcExcelHelper::rentang(3, $r, 10, $r), 'F59E0B']];
            MtcExcelHelper::grafik($ws, $idGrafik, $judulGrafik, MtcExcelHelper::rentang(3, $subRow, 10, $subRow), 8, $batang, $garis, $kiri, $kanan, true);
        }

        // SPAREPART YANG DI PAKAI mulai B18
        $ws->setCellValue('B18', 'SPAREPART YANG DI PAKAI');
        $ws->getStyle('B18')->getFont()->setBold(true);
        $ws->mergeCells('C18:Y18');
        $ws->setCellValue('C18', 'Bulan : ' . strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]) . ' ' . $p['tahun']);
        $ws->getStyle('C18')->getFont()->setBold(true);

        $ws->setCellValue('B19', 'Divisi');
        $ws->mergeCells('C19:D19');
        $ws->setCellValue('C19', 'WEEK 1');
        $ws->setCellValue('E19', 'QTY');
        $ws->mergeCells('F19:G19');
        $ws->setCellValue('F19', 'Harga Price ');
        $ws->setCellValue('H19', 'QTY AKHIR');
        $ws->mergeCells('I19:J19');
        $ws->setCellValue('I19', 'TGL');

        $ws->setCellValue('K19', 'WEEK 2');
        $ws->setCellValue('L19', 'Harga Price ');
        $ws->setCellValue('M19', 'QTY AKHIR');
        $ws->setCellValue('N19', 'QTY');
        $ws->setCellValue('O19', 'TGL');

        $ws->setCellValue('P19', 'WEEK 3');
        $ws->setCellValue('Q19', 'TGL');
        $ws->setCellValue('R19', 'Harga Price ');
        $ws->setCellValue('S19', 'QTY AKHIR');
        $ws->setCellValue('T19', 'QTY');

        $ws->setCellValue('U19', 'WEEK 4');
        $ws->setCellValue('V19', 'TGL');
        $ws->setCellValue('W19', 'Harga Price ');
        $ws->setCellValue('X19', 'QTY AKHIR');
        $ws->setCellValue('Y19', 'QTY');

        MtcExcelHelper::headerStyle($ws, 'B19:Y19');

        $per = collect($l['sparepartMingguan'])->groupBy(fn ($x) => trim((string) ($x['divisi'] ?? '')));
        $r = 20;
        foreach (['Sewing', 'Headrest', 'Saidan', 'Utility'] as $divisi) {
            $g = $per->get($divisi, collect());
            $mingguData = [];
            $tinggi = 1;
            for ($w = 1; $w <= 4; $w++) {
                $mingguData[$w] = $g->where('minggu', $w)->values();
                $tinggi = max($tinggi, $mingguData[$w]->count());
            }
            for ($i = 0; $i < $tinggi; $i++) {
                $ws->setCellValue("B{$r}", $divisi);

                $w1 = $mingguData[1]->get($i);
                $ws->mergeCells("C{$r}:D{$r}");
                $ws->setCellValue("C{$r}", $w1 ? $w1['part_name'] : null);
                $ws->setCellValue("E{$r}", $w1['qty'] ?? null);
                $ws->mergeCells("F{$r}:G{$r}");
                $ws->setCellValue("F{$r}", $w1['harga'] ?? null);
                $ws->setCellValue("H{$r}", $w1['qty_akhir'] ?? null);
                $ws->mergeCells("I{$r}:J{$r}");
                $ws->setCellValue("I{$r}", $w1['tgl'] ?? null);

                $w2 = $mingguData[2]->get($i);
                $ws->setCellValue("K{$r}", $w2 ? $w2['part_name'] : null);
                $ws->setCellValue("L{$r}", $w2['harga'] ?? null);
                $ws->setCellValue("M{$r}", $w2['qty_akhir'] ?? null);
                $ws->setCellValue("N{$r}", $w2['qty'] ?? null);
                $ws->setCellValue("O{$r}", $w2['tgl'] ?? null);

                $w3 = $mingguData[3]->get($i);
                $ws->setCellValue("P{$r}", $w3 ? $w3['part_name'] : null);
                $ws->setCellValue("Q{$r}", $w3['tgl'] ?? null);
                $ws->setCellValue("R{$r}", $w3['harga'] ?? null);
                $ws->setCellValue("S{$r}", $w3['qty_akhir'] ?? null);
                $ws->setCellValue("T{$r}", $w3['qty'] ?? null);

                $w4 = $mingguData[4]->get($i);
                $ws->setCellValue("U{$r}", $w4 ? $w4['part_name'] : null);
                $ws->setCellValue("V{$r}", $w4['tgl'] ?? null);
                $ws->setCellValue("W{$r}", $w4['harga'] ?? null);
                $ws->setCellValue("X{$r}", $w4['qty_akhir'] ?? null);
                $ws->setCellValue("Y{$r}", $w4['qty'] ?? null);

                $r++;
            }
        }
        MtcExcelHelper::borderTipis($ws, 'B19:Y' . ($r - 1));

        foreach (['B' => 14, 'C' => 22, 'D' => 10, 'E' => 6, 'F' => 12, 'G' => 6, 'H' => 10, 'I' => 11, 'J' => 6, 'K' => 22, 'L' => 12, 'M' => 10, 'N' => 6, 'O' => 11, 'P' => 22, 'Q' => 11, 'R' => 12, 'S' => 10, 'T' => 6, 'U' => 22, 'V' => 11, 'W' => 12, 'X' => 10, 'Y' => 6] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }
    }

    /**
     * Sheet "REPORT PENANGANAN " (persis template Drive A2:AB76).
     */
    private function sheetReportPenanganan(Worksheet $ws, array $l): void
    {
        $ws->setTitle('REPORT PENANGANAN ');

        $p = $l['periode'];
        $first = collect($l['listProblem'])->first(fn ($it) => !empty($it['ada_analisa'])) ?? collect($l['listProblem'])->first();
        $rrf = $first ? Rrf::with(['mtcRepair', 'photos', 'approvals.user:id,name'])->find($first['rrf_id']) : null;
        $x = $rrf ? RrfAnalysis::where('rrf_id', $rrf->id)->first() : null;

        $ws->mergeCells('A2:C6');
        $ws->setCellValue('A2', 'PT. Fuji Seat Indonesia');
        $ws->mergeCells('D2:Y6');
        $ws->setCellValue('D2', 'ACTIVITY REDUCE LINE STOP ');
        $ws->setCellValue('Z2', 'Approved');
        $ws->setCellValue('AA2', 'Checked');
        $ws->setCellValue('AB2', 'Prepared');
        $ws->mergeCells('Z3:Z5');
        $ws->mergeCells('AA3:AA5');
        $ws->mergeCells('AB3:AB5');
        $ws->setCellValue('Z6', 'Manager');
        $ws->setCellValue('AA6', 'Supervisor');
        $ws->setCellValue('AB6', 'Foreman');
        $ws->getStyle('A2:AB6')->applyFromArray([
            'font'      => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        $ws->mergeCells('A7:B7');
        $ws->setCellValue('A7', 'Line');
        $ws->setCellValue('C7', ': ');
        $ws->mergeCells('D7:F7');
        $ws->setCellValue('D7', $first['line'] ?? '-');
        $ws->mergeCells('G7:H7');
        $ws->setCellValue('G7', 'PIC :');
        $ws->mergeCells('I7:K7');
        $ws->setCellValue('I7', $first['pic'] ?? '-');
        $ws->mergeCells('L7:N7');
        $ws->setCellValue('L7', 'Month');
        $ws->setCellValue('O7', ': ');
        $ws->mergeCells('P7:U7');
        $ws->setCellValue('P7', strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]) . ' ' . $p['tahun']);
        $ws->mergeCells('V7:Y7');
        $ws->setCellValue('V7', 'Week :');
        $ws->mergeCells('Z7:AB7');
        $ws->setCellValue('Z7', $p['minggu'] ?? '-');
        MtcExcelHelper::borderTipis($ws, 'A7:AB7');

        // Kiri: 1. Monthly, 2. Weekly, 3. Pareto Chart
        $ws->setCellValue('A8', '1. Monthly');
        $ws->setCellValue('A28', '2. Weekly');
        $ws->setCellValue('A46', '3. Pareto Chart');
        $ws->getStyle('A8')->getFont()->setBold(true);
        $ws->getStyle('A28')->getFont()->setBold(true);
        $ws->getStyle('A46')->getFont()->setBold(true);

        // Kanan: 4. Counter Measure
        $ws->setCellValue('L8', '4. Counter Measure');
        $ws->getStyle('L8')->getFont()->setBold(true);
        $ws->mergeCells('L9:M9');
        $ws->setCellValue('L9', 'Problem  :');
        $ws->mergeCells('N9:AB9');
        $ws->setCellValue('N9', $first['problem'] ?? '-');

        $ws->setCellValue('L12', 'Analisa (Why Analyst )');
        $ws->getStyle('L12')->getFont()->setBold(true);
        $ws->mergeCells('L13:M14');
        $ws->setCellValue('L13', '4M');
        $ws->mergeCells('N13:P14');
        $ws->setCellValue('N13', 'Potensi Problem');
        $ws->mergeCells('Q13:Q14');
        $ws->setCellValue('Q13', 'Std');
        $ws->mergeCells('R13:R14');
        $ws->setCellValue('R13', 'Act');
        $ws->mergeCells('S13:T14');
        $ws->setCellValue('S13', 'Genba Result');
        MtcExcelHelper::headerStyle($ws, 'L13:T14');

        $cek = collect($x?->cek_4m ?? []);
        $r4m = 15;
        foreach (['MAN', 'Machine (tools)', 'Material', 'Method'] as $idx => $kat) {
            $item = $cek->get($idx);
            $ws->setCellValue("L{$r4m}", $kat);
            $ws->mergeCells("N{$r4m}:P{$r4m}");
            $ws->setCellValue("N{$r4m}", $item['potensi'] ?? '');
            $ws->setCellValue("Q{$r4m}", $item['std'] ?? '');
            $ws->setCellValue("R{$r4m}", $item['act'] ?? '');
            $ws->setCellValue("S{$r4m}", $item['hasil'] ?? '');
            $r4m += 5;
        }
        MtcExcelHelper::borderTipis($ws, 'L13:T36');

        for ($w = 1; $w <= 5; $w++) {
            $rw = 14 + $w;
            $ws->setCellValue("U{$rw}", "Why{$w}");
            $ws->mergeCells("V{$rw}:Y{$rw}");
            $ws->setCellValue("V{$rw}", MtcExcelHelper::aman($x?->{"why_{$w}"} ?? ''));
        }
        MtcExcelHelper::borderTipis($ws, 'U15:Y19');

        $ws->setCellValue('L38', 'Counter Measure ( 5W + 1H )');
        $ws->getStyle('L38')->getFont()->setBold(true);
        foreach ([['L', 'M', 'What'], ['N', 'O', 'When'], ['P', 'Q', 'Where'], ['R', 'S', 'Who'], ['T', 'X', 'Why'], ['Y', 'AB', 'How']] as [$c1, $c2, $lbl]) {
            $ws->mergeCells("{$c1}39:{$c2}39");
            $ws->setCellValue("{$c1}39", $lbl);
        }
        MtcExcelHelper::headerStyle($ws, 'L39:AB39');
        foreach ([['L', 'M', $x?->cm_what], ['N', 'O', $x?->cm_when], ['P', 'Q', $x?->cm_where], ['R', 'S', $x?->cm_who], ['T', 'X', $x?->cm_why], ['Y', 'AB', $x?->cm_how]] as [$c1, $c2, $val]) {
            $ws->mergeCells("{$c1}40:{$c2}44");
            $ws->setCellValue("{$c1}40", MtcExcelHelper::aman($val ?? ''));
        }
        MtcExcelHelper::borderTipis($ws, 'L40:AB44');

        $ws->setCellValue('L45', 'Penanggulangan');
        $ws->mergeCells('N45:AB45');
        $ws->setCellValue('N45', MtcExcelHelper::aman($rrf?->counter_measure ?? ''));

        $ws->setCellValue('L46', 'Before ');
        $ws->setCellValue('R46', 'After');
        $ws->setCellValue('Z46', 'Evaluasi');
        $ws->mergeCells('Z47:AB60');
        $ws->setCellValue('Z47', MtcExcelHelper::aman($x?->evaluasi ?? ''));
        MtcExcelHelper::borderTipis($ws, 'L46:AB60');

        $ws->setCellValue('A63', 'FOTO PROBLEM');
        $ws->getStyle('A63')->getFont()->setBold(true);
        MtcExcelHelper::borderTipis($ws, 'A64:AB75');

        if ($rrf) {
            foreach (['before' => 'L', 'after' => 'R'] as $tipe => $kol) {
                $f = $rrf->photos->where('tipe', $tipe)->first();
                if ($f) {
                    MtcExcelHelper::foto($ws, Storage::disk('public')->path($f->file_path), "{$kol}47", 4, 110);
                }
            }
        }
    }
}
