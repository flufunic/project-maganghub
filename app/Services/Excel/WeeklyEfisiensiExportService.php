<?php

namespace App\Services\Excel;

use App\Services\LaporanWeeklyService;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Excel format "WEEKLY REPORT EFFISIENSI LANTAI 1 / LANTAI 2"
 * dengan 4 sheet persis seperti template di Google Drive:
 *  1. Data base
 *  2. data Resume
 *  3. Laporan
 *  4. LIST SPARE PART <BULAN> <TAHUN>
 */
class WeeklyEfisiensiExportService
{
    public function build(array $w, array $spareparts = []): Spreadsheet
    {
        $wb = new Spreadsheet();

        $p = $w['periode'];
        $blnNama = strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]);
        $spareSheetName = "LIST SPARE PART {$blnNama} {$p['tahun']}";

        $this->sheetDatabase($wb->getActiveSheet(), $w);
        $this->sheetResume($wb->createSheet(), $w);
        $this->sheetLaporan($wb->createSheet(), $w);
        $this->sheetSparepart($wb->createSheet(), $w, $spareSheetName, $spareparts);

        $wb->setActiveSheetIndex(2); // Buka sheet Laporan secara default

        return $wb;
    }

    private function sheetDatabase(Worksheet $ws, array $w): void
    {
        $ws->setTitle('Data base');

        $p = $w['periode'];
        $s = $w['setting'];
        $hari = $p['hari'];
        $blnNama = strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]);

        $ws->setCellValue('D2', (float) $s['waktu_normal']);
        $ws->setCellValue('B3', 'Plant : ' . $s['plant']);
        $ws->setCellValue('D3', (int) $s['jumlah_mesin']);

        $ws->setCellValue('B4', 'No');
        $ws->setCellValue('C4', 'Item Input');
        $ws->setCellValue('D4', "Bulan : {$blnNama} {$p['tahun']}");
        MtcExcelHelper::headerStyle($ws, 'B4:AH4');

        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(3 + $d); // D=4 .. AH=34
            $ws->setCellValue("{$col}5", $d);
        }
        foreach (['AL', 'AM', 'AN', 'AO', 'AP'] as $idx => $col) {
            $ws->setCellValue("{$col}5", 'W' . ($idx + 1));
        }
        MtcExcelHelper::headerStyle($ws, 'D5:AH5');
        MtcExcelHelper::headerStyle($ws, 'AL5:AP5');

        $items = [
            7  => [1, 'Jumlah Mesin'],
            8  => [2, 'Total mesin yang terjadi downtime'],
            9  => [3, 'Total downtime'],
            10 => [4, 'Waktu Normal'],
            11 => [5, 'Waktu Kerja efektif'],
            12 => [6, 'Mesin yang bekerja dengan normal'],
            13 => [7, 'Waktu kerja efektif total'],
            14 => [8, 'Freqwensi Problem'],
            15 => [9, 'Effisiensi'],
            16 => [10, 'Part Rusak'],
            17 => [11, 'Part Aus'],
            18 => [12, 'Penurunan mutu (Life Time)'],
            19 => [13, 'Kabel putus by accident'],
            20 => [14, 'Lain-lain by accident'],
            21 => [15, 'Rusak by human error'],
            22 => [16, 'Kabel putus by human error'],
            23 => [17, 'Tidak Jelas'],
            24 => [18, 'Cost Spare Part'],
            25 => [19, 'Cost Overtime'],
        ];

        foreach ($items as $r => [$no, $nama]) {
            $ws->setCellValue("B{$r}", $no);
            $ws->setCellValue("C{$r}", $nama);
            $ws->setCellValue("AK{$r}", $nama);
        }

        // Hitung data harian dari RRF
        $rrfByDay = collect($w['rrf'])->groupBy(fn ($r) => (int) substr((string) $r['tanggal'], 0, 2));
        $katKeys = array_keys(LaporanWeeklyService::KATEGORI);

        for ($d = 1; $d <= 31; $d++) {
            $col = Coordinate::stringFromColumnIndex(3 + $d);
            $hk = 0;
            if ($d <= $hari) {
                $kal = $w['hariKalender'][$d - 1] ?? null;
                $hk = ($kal && empty($kal['libur'])) ? 1 : 0;
            }
            $ws->setCellValue("{$col}6", $hk);
            $ws->setCellValue("{$col}7", "=\$D\$3*{$col}6");
            $ws->setCellValue("{$col}10", "=\$D\$2*{$col}6");
            $ws->setCellValue("{$col}11", "={$col}10-{$col}9");
            $ws->setCellValue("{$col}12", "={$col}7-{$col}8");
            $ws->setCellValue("{$col}13", "={$col}12*{$col}11");
            $ws->setCellValue("{$col}15", "=IFERROR({$col}13/({$col}10*{$col}7),0)");
            $ws->setCellValue("{$col}16", "=SUM({$col}17:{$col}23)");

            $g = $rrfByDay->get($d, collect());
            $ws->setCellValue("{$col}8", $g->pluck('line')->unique()->count());
            $ws->setCellValue("{$col}9", $g->sum('menit'));
            $ws->setCellValue("{$col}14", $g->count());

            foreach ($katKeys as $kIdx => $kat) {
                $ws->setCellValue($col . (17 + $kIdx), $g->where('kategori', $kat)->count());
            }
            $ws->setCellValue("{$col}24", 0);
            $ws->setCellValue("{$col}25", 0);
        }

        // Kolom mingguan AL..AP (W1: 1-7, W2: 8-14, W3: 15-21, W4: 22-28, W5: 29-31)
        $weekRanges = [
            'AL' => ['D', 'J'],   // 1..7
            'AM' => ['K', 'Q'],   // 8..14
            'AN' => ['R', 'X'],   // 15..21
            'AO' => ['Y', 'AE'],  // 22..28
            'AP' => ['AF', 'AH'], // 29..31
        ];
        $mingguByNo = collect($w['minggu'])->keyBy('minggu');
        $wNo = 1;
        foreach ($weekRanges as $col => [$cStart, $cEnd]) {
            $mw = $mingguByNo->get($wNo);
            $ws->setCellValue("{$col}6", "=SUM({$cStart}6:{$cEnd}6)");
            $ws->setCellValue("{$col}7", "=\$D\$3*{$col}6");
            $ws->setCellValue("{$col}8", "=SUM({$cStart}8:{$cEnd}8)");
            $ws->setCellValue("{$col}9", "=SUM({$cStart}9:{$cEnd}9)");
            $ws->setCellValue("{$col}10", "=\$D\$2*{$col}6");
            $ws->setCellValue("{$col}11", "={$col}10-{$col}9");
            $ws->setCellValue("{$col}12", "={$col}7-{$col}8");
            $ws->setCellValue("{$col}13", "={$col}12*{$col}11");
            $ws->setCellValue("{$col}14", "=SUM({$cStart}14:{$cEnd}14)");
            $ws->setCellValue("{$col}15", "=IFERROR({$col}13/({$col}10*{$col}7),0)");
            for ($rk = 16; $rk <= 23; $rk++) {
                $ws->setCellValue("{$col}{$rk}", "=SUM({$cStart}{$rk}:{$cEnd}{$rk})");
            }
            $ws->setCellValue("{$col}24", (int) ($mw['cost_spare'] ?? 0));
            $ws->setCellValue("{$col}25", (int) ($mw['cost_overtime'] ?? 0));
            $wNo++;
        }

        $ws->getStyle('D15:AP15')->getNumberFormat()->setFormatCode('0.00%');
        MtcExcelHelper::borderTipis($ws, 'B4:AH25');
        MtcExcelHelper::borderTipis($ws, 'AK5:AP25');

        $ws->setCellValue('B27', 'LIST PEMAKAIAN SPARE PART');
        $ws->getStyle('B27')->getFont()->setBold(true);

        $ws->getColumnDimension('B')->setWidth(5);
        $ws->getColumnDimension('C')->setWidth(32);
        $ws->getColumnDimension('AK')->setWidth(32);
        for ($c = 4; $c <= 34; $c++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(5.5);
        }
        for ($c = 38; $c <= 42; $c++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(11);
        }
    }

    private function sheetResume(Worksheet $ws, array $w): void
    {
        $ws->setTitle('data Resume');

        $p = $w['periode'];
        $s = $w['setting'];
        $blnNama = strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]);
        $cols = ['E', 'F', 'G', 'H', 'I'];
        $dbCols = ['AL', 'AM', 'AN', 'AO', 'AP'];

        $effMesinTarget = ((float) $s['target_eff_mesin']) / 100;
        $effWaktuTarget = ((float) $s['target_eff_waktu']) / 100;
        $mttrTarget = (float) $s['target_mttr'];

        // 1. Efektifitas Mesin
        $ws->setCellValue('E2', "Bulan : {$blnNama} {$p['tahun']}");
        $ws->setCellValue('B4', '1. Efektifitas Mesin');
        $ws->setCellValue('D4', 'Total Mesin');
        $ws->setCellValue('D5', 'Jumlah mesin yang Problem ');
        $ws->setCellValue('D6', 'Eff');
        $ws->setCellValue('D7', 'Target');
        $ws->setCellValue('D8', 'Average');

        foreach ($cols as $i => $c) {
            $db = $dbCols[$i];
            $ws->setCellValue("{$c}3", $i + 1);
            $ws->setCellValue("{$c}4", "='Data base'!{$db}7");
            $ws->setCellValue("{$c}5", "='Data base'!{$db}8");
            $ws->setCellValue("{$c}6", "=IFERROR(({$c}4-{$c}5)/{$c}4,0)");
            $ws->setCellValue("{$c}7", $effMesinTarget);
            $ws->setCellValue("{$c}8", "=IFERROR({$c}5/20,0)");
        }
        $ws->getStyle('E6:I7')->getNumberFormat()->setFormatCode('0.00%');

        // 2. Efektifitas Waktu Operasional Mesin
        $ws->setCellValue('E10', "Bulan : {$blnNama} {$p['tahun']}");
        $ws->setCellValue('B12', '2. Efektifitas Waktu Operasional Mesin');
        $ws->setCellValue('D12', 'Total Downtime');
        $ws->setCellValue('D13', 'Efektiftas Waktu Mesin');
        $ws->setCellValue('D14', 'Eff');
        $ws->setCellValue('D15', 'Target');
        $ws->setCellValue('D16', 'Average');

        foreach ($cols as $i => $c) {
            $db = $dbCols[$i];
            $ws->setCellValue("{$c}11", 'w' . ($i + 1));
            $ws->setCellValue("{$c}12", "='Data base'!{$db}9");
            $ws->setCellValue("{$c}13", "='Data base'!{$db}13");
            $ws->setCellValue("{$c}14", "='Data base'!{$db}15");
            $ws->setCellValue("{$c}15", $effWaktuTarget);
            $ws->setCellValue("{$c}16", "=IFERROR('Data base'!{$db}11/'Data base'!{$db}6,0)");
        }
        $ws->getStyle('E14:I15')->getNumberFormat()->setFormatCode('0.00%');

        // 3. MTTR
        $ws->setCellValue('E18', "Bulan : {$blnNama} {$p['tahun']}");
        $ws->setCellValue('B20', '3. MTTR');
        $ws->setCellValue('D20', 'Freqwensi');
        $ws->setCellValue('D21', 'MTTR');
        $ws->setCellValue('D22', 'Target');

        foreach ($cols as $i => $c) {
            $db = $dbCols[$i];
            $ws->setCellValue("{$c}19", 'w' . ($i + 1));
            $ws->setCellValue("{$c}20", "='Data base'!{$db}14");
            $ws->setCellValue("{$c}21", "=IFERROR({$c}12/{$c}20,0)");
            $ws->setCellValue("{$c}22", $mttrTarget);
        }

        // 4. Spesifikasi Problem
        $ws->setCellValue('E24', "Bulan : {$blnNama} {$p['tahun']}");
        $ws->setCellValue('B26', '4. Spesifikasi Problem');
        $spes = [
            26 => ['Part Rusak', 16],
            27 => ['Part Aus', 17],
            28 => ['Penurunan mutu', 18],
            29 => ['Kabel putus by accident', 19],
            30 => ['Lain-lain by accident', 20],
            31 => ['Rusak by human error', 21],
            32 => ['Kabel putus by human', 22],
            33 => ['Tidak Jelas', 23],
        ];
        foreach ($cols as $i => $c) {
            $ws->setCellValue("{$c}25", 'w' . ($i + 1));
        }
        foreach ($spes as $r => [$lbl, $dbRow]) {
            $ws->setCellValue("D{$r}", $lbl);
            foreach ($cols as $i => $c) {
                $db = $dbCols[$i];
                $ws->setCellValue("{$c}{$r}", "='Data base'!{$db}{$dbRow}");
            }
        }

        // 5. Cost
        $ws->setCellValue('E35', "Bulan : {$blnNama} {$p['tahun']}");
        $ws->setCellValue('B37', '5. Cost');
        $ws->setCellValue('D37', 'Cost Spare Part');
        $ws->setCellValue('D38', 'Cost Overtime');
        $ws->setCellValue('D39', 'Acc');
        foreach ($cols as $i => $c) {
            $db = $dbCols[$i];
            $ws->setCellValue("{$c}36", 'w' . ($i + 1));
            $ws->setCellValue("{$c}37", "='Data base'!{$db}24");
            $ws->setCellValue("{$c}38", "='Data base'!{$db}25");
            $ws->setCellValue("{$c}39", $i === 0 ? "={$c}37+{$c}38" : '=' . $cols[$i - 1] . "39+{$c}37+{$c}38");
        }
        $ws->getStyle('E37:I39')->getNumberFormat()->setFormatCode('"Rp" #,##0');

        foreach (['B4:I8', 'B12:I16', 'B20:I22', 'B26:I33', 'B37:I39'] as $rng) {
            MtcExcelHelper::borderTipis($ws, $rng);
        }

        $ws->getColumnDimension('B')->setWidth(28);
        $ws->getColumnDimension('D')->setWidth(26);
        foreach ($cols as $c) {
            $ws->getColumnDimension($c)->setWidth(12);
        }
    }

    private function sheetLaporan(Worksheet $ws, array $w): void
    {
        $ws->setTitle('Laporan');

        $p = $w['periode'];
        $s = $w['setting'];
        $blnNama = strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]);
        $mingguList = collect($w['minggu'])->keyBy('minggu');
        $catBulan = $w['catatanBulan'] ?? [];

        $ws->mergeCells('B2:AA4');
        $ws->setCellValue('B2', "WEEKLY REPORT MAINTENANCE - {$s['plant']} ({$blnNama} {$p['tahun']})");
        $ws->getStyle('B2')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 15],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        // Judul section 1..3
        $ws->setCellValue('B6', '1. Efektifitas Mesin');
        $ws->setCellValue('K6', '2. Efektifitas Waktu Operasional Mesin');
        $ws->setCellValue('T6', '3. MTTR ( Mean Time To Repair )');
        foreach (['B6', 'K6', 'T6'] as $cell) {
            $ws->getStyle($cell)->getFont()->setBold(true)->setSize(11);
        }

        // Komentar Week 1..4 di bawah grafik 1..3 (baris 22..45)
        $ws->setCellValue('B22', 'Koment :');
        $ws->setCellValue('K22', 'Koment :');
        $ws->setCellValue('T22', 'Koment :');

        for ($wk = 1; $wk <= 4; $wk++) {
            $r = 23 + ($wk - 1) * 6;
            $mw = $mingguList->get($wk);
            $cat = $mw['catatan'] ?? [];

            $ws->setCellValue("B{$r}", "WEEK {$wk}");
            $ws->setCellValue("C{$r}", 'Mesin Banyak Problem');
            $ws->mergeCells("H{$r}:I{$r}");
            $ws->setCellValue("H{$r}", $mw['mesin_banyak']['problem'] ?? '-');
            $ws->setCellValue('C' . ($r + 2), 'Nama Line');
            $ws->mergeCells('H' . ($r + 2) . ':I' . ($r + 2));
            $ws->setCellValue('H' . ($r + 2), $mw['mesin_banyak']['line'] ?? '-');
            $ws->setCellValue('C' . ($r + 4), 'Terakhir Preventife');
            $ws->mergeCells('H' . ($r + 4) . ':I' . ($r + 4));
            $ws->setCellValue('H' . ($r + 4), $cat['preventive'] ?? 'Belum Ada Preventife');

            $ws->setCellValue("K{$r}", "WEEK {$wk}");
            $ws->setCellValue("L{$r}", 'Mesin Dengan Penanganan Terlama');
            $ws->mergeCells("O{$r}:R{$r}");
            $ws->setCellValue("O{$r}", $mw['terlama']['problem'] ?? '-');
            $ws->setCellValue('L' . ($r + 3), 'Kendala Yang Di alami');
            $ws->mergeCells('O' . ($r + 3) . ':R' . ($r + 3));
            $ws->setCellValue('O' . ($r + 3), $cat['komentar_waktu'] ?? '-');

            $ws->setCellValue("T{$r}", "WEEK {$wk}");
            $ws->setCellValue("U{$r}", 'Kendala Yang Di alami');
            $ws->mergeCells("X{$r}:AA{$r}");
            $ws->setCellValue("X{$r}", $cat['kendala_mttr'] ?? '-');

            MtcExcelHelper::borderTipis($ws, "B{$r}:I" . ($r + 4));
            MtcExcelHelper::borderTipis($ws, "K{$r}:R" . ($r + 4));
            MtcExcelHelper::borderTipis($ws, "T{$r}:AA" . ($r + 4));
        }

        // Section 4, 5, 6
        $ws->setCellValue('B47', '4. Pareto Problem');
        $ws->setCellValue('K47', '5. Cost');
        $ws->setCellValue('T47', '6. HighLIght Problem');
        foreach (['B47', 'K47', 'T47'] as $cell) {
            $ws->getStyle($cell)->getFont()->setBold(true)->setSize(11);
        }

        // Highlight Problem Week 1..4 di T48..AA87
        for ($wk = 1; $wk <= 4; $wk++) {
            $r = 48 + ($wk - 1) * 10;
            $mw = $mingguList->get($wk);
            $cat = $mw['catatan'] ?? [];
            $top = $mw['terlama'] ?? null;

            $ws->setCellValue("T{$r}", "Week {$wk}");
            $ws->setCellValue("U{$r}", 'Problem :');
            $ws->setCellValue("Z{$r}", 'Downtime :');
            $ws->setCellValue("AA{$r}", $top['menit'] ?? 0);

            $ws->mergeCells('V' . ($r + 1) . ':AA' . ($r + 1));
            $ws->setCellValue('V' . ($r + 1), $top['problem'] ?? '-');
            $ws->setCellValue('U' . ($r + 2), 'RootCause :');
            $ws->mergeCells('V' . ($r + 3) . ':AA' . ($r + 3));
            $ws->setCellValue('V' . ($r + 3), $top['root_cause'] ?? '-');
            $ws->setCellValue('U' . ($r + 5), 'Countermeasure');
            $ws->mergeCells('V' . ($r + 6) . ':AA' . ($r + 6));
            $ws->setCellValue('V' . ($r + 6), $top['counter_measure'] ?? '-');
            $ws->setCellValue('U' . ($r + 8), 'Intropeksi :');
            $ws->mergeCells('V' . ($r + 8) . ':AA' . ($r + 8));
            $ws->setCellValue('V' . ($r + 8), $cat['introspeksi'] ?? '-');

            MtcExcelHelper::borderTipis($ws, "T{$r}:AA" . ($r + 8));
        }

        // Komentar 4 & 5 di B63..R87
        $ws->setCellValue('B63', 'Koment :');
        $ws->setCellValue('K63', 'Koment :');
        for ($wk = 1; $wk <= 4; $wk++) {
            $r = 64 + ($wk - 1) * 6;
            $mw = $mingguList->get($wk);
            $cat = $mw['catatan'] ?? [];

            $ws->setCellValue("B{$r}", "WEEK {$wk}");
            $ws->setCellValue("C{$r}", 'Penjelasan Problem nya');
            $ws->mergeCells("F{$r}:I{$r}");
            $ws->setCellValue("F{$r}", $cat['penanganan'] ?? '-');
            $ws->setCellValue('C' . ($r + 3), 'Tindakan Yang Sudah Di Lakukan');
            $ws->mergeCells('F' . ($r + 3) . ':I' . ($r + 3));
            $ws->setCellValue('F' . ($r + 3), $mw['terlama']['counter_measure'] ?? '-');

            $ws->setCellValue("K{$r}", "WEEK {$wk}");
            $ws->setCellValue("L{$r}", 'Nama Spare Part Yang Banyak Di Gunakan');
            $ws->mergeCells("O{$r}:R{$r}");
            $ws->setCellValue("O{$r}", $mw['sparepart_top']['part_name'] ?? 'Tidak Ada');
            $ws->setCellValue('L' . ($r + 3), 'Keterangan Penyebabnya');
            $ws->mergeCells('O' . ($r + 3) . ':R' . ($r + 3));
            $ws->setCellValue('O' . ($r + 3), $cat['ket_sparepart'] ?? '-');

            MtcExcelHelper::borderTipis($ws, "B{$r}:I" . ($r + 4));
            MtcExcelHelper::borderTipis($ws, "K{$r}:R" . ($r + 4));
        }

        // Section 7, 8, 9
        $ws->setCellValue('B88', '7. Hasil Pengamatan Bulan ini');
        $ws->getStyle('B88')->getFont()->setBold(true);
        $pengamatan = $catBulan['pengamatan'] ?? [];
        for ($i = 1; $i <= 4; $i++) {
            $r = 89 + ($i - 1) * 2;
            $ws->setCellValue("B{$r}", $i);
            $ws->mergeCells("C{$r}:I" . ($r + 1));
            $ws->setCellValue("C{$r}", $pengamatan[$i - 1] ?? '');
        }
        MtcExcelHelper::borderTipis($ws, 'B89:I96');

        $ws->setCellValue('K88', '8. Activity Plan Bulan Selanjutnya');
        $ws->getStyle('K88')->getFont()->setBold(true);
        $ws->setCellValue('K89', 'No');
        $ws->mergeCells('L89:N89');
        $ws->setCellValue('L89', 'Background');
        $ws->mergeCells('O89:R89');
        $ws->setCellValue('O89', 'Activity');
        $ws->setCellValue('S89', 'Target');
        $ws->setCellValue('T89', 'PIC');
        foreach (['U' => 'W1', 'V' => 'W2', 'W' => 'W3', 'X' => 'W4', 'Y' => 'W5'] as $c => $lbl) {
            $ws->setCellValue("{$c}89", $lbl);
        }
        $ws->mergeCells('Z89:AA89');
        $ws->setCellValue('Z89', 'Keterangan');
        MtcExcelHelper::headerStyle($ws, 'K89:AA89');

        $plans = $catBulan['activity_plan'] ?? [];
        for ($i = 1; $i <= 4; $i++) {
            $r = 91 + ($i - 1) * 2;
            $pl = $plans[$i - 1] ?? [];
            $ws->setCellValue("K{$r}", $i);
            $ws->mergeCells("L{$r}:N" . ($r + 1));
            $ws->setCellValue("L{$r}", $pl['background'] ?? '');
            $ws->mergeCells("O{$r}:R" . ($r + 1));
            $ws->setCellValue("O{$r}", $pl['activity'] ?? '');
            $ws->setCellValue("S{$r}", $pl['target'] ?? '');
            $ws->setCellValue("T{$r}", $pl['pic'] ?? '');
            $ws->mergeCells("Z{$r}:AA" . ($r + 1));
            $ws->setCellValue("Z{$r}", $pl['keterangan'] ?? '');
        }
        MtcExcelHelper::borderTipis($ws, 'K90:AA98');

        $ws->setCellValue('B99', '9. Advice Pimpinan :');
        $ws->mergeCells('B100:N106');
        $ws->setCellValue('B100', $catBulan['advice'] ?? '');
        $ws->setCellValue('P99', 'Hasil Follow bulan lalu :');
        $ws->mergeCells('P100:AA106');
        $ws->setCellValue('P100', $catBulan['follow_up'] ?? '');
        MtcExcelHelper::borderTipis($ws, 'B99:AA106');

        // Lebar kolom B..AA
        for ($c = 2; $c <= 27; $c++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(7.5);
        }
    }

    private function sheetSparepart(Worksheet $ws, array $w, string $sheetName, array $spareparts): void
    {
        $ws->setTitle(mb_substr($sheetName, 0, 31));

        $p = $w['periode'];
        $blnNama = strtoupper(MtcExcelHelper::BULAN[$p['bulan'] - 1]);

        $ws->mergeCells('C2:N2');
        $ws->setCellValue('C2', 'LIST SPARE PART MESIN ');
        $ws->getStyle('C2')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 14],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $headers = [
            'B' => "Bulan: {$blnNama}", 'C' => 'NO', 'D' => 'PART CODE', 'E' => 'PRODUCT NAME',
            'F' => 'MACHINE AREAS', 'G' => 'RANK', 'H' => 'STOCK STD', 'I' => 'STOCK IN',
            'J' => 'STOCK OUT', 'K' => 'STOCK ACT', 'L' => 'HARGA ', 'M' => 'TOTAL', 'N' => 'KET.',
        ];
        foreach ($headers as $c => $lbl) {
            $ws->setCellValue("{$c}4", $lbl);
        }
        MtcExcelHelper::headerStyle($ws, 'B4:N4');

        $perMinggu = collect($spareparts)->groupBy('minggu');
        $no = 1;
        for ($wk = 1; $wk <= 5; $wk++) {
            $startRow = 5 + ($wk - 1) * 6;
            $ws->mergeCells("B{$startRow}:B" . ($startRow + 5));
            $ws->setCellValue("B{$startRow}", "WEEK {$wk}");
            $ws->getStyle("B{$startRow}")->applyFromArray([
                'font'      => ['bold' => true],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);

            $items = $perMinggu->get($wk, collect())->values();
            for ($i = 0; $i < 6; $i++) {
                $r = $startRow + $i;
                $it = $items->get($i);
                $ws->setCellValue("C{$r}", $no++);
                if ($it) {
                    $ws->setCellValue("D{$r}", $it['model_type'] ?? '');
                    $ws->setCellValue("E{$r}", $it['part_name'] ?? '');
                    $ws->setCellValue("F{$r}", $it['divisi'] ?? '');
                    $ws->setCellValue("J{$r}", $it['qty'] ?? 0);
                    $ws->setCellValue("K{$r}", $it['qty_akhir'] ?? '');
                    $ws->setCellValue("L{$r}", $it['harga'] ?? 0);
                    $ws->setCellValue("M{$r}", "=J{$r}*L{$r}");
                    $ws->setCellValue("N{$r}", ($it['rrf_no'] ?? '') . ($it['tgl'] ? " ({$it['tgl']})" : ''));
                }
            }
        }
        MtcExcelHelper::borderTipis($ws, 'B4:N34');
        $ws->getStyle('L5:M34')->getNumberFormat()->setFormatCode('"Rp" #,##0');

        foreach (['B' => 12, 'C' => 5, 'D' => 14, 'E' => 28, 'F' => 16, 'G' => 8, 'H' => 10, 'I' => 10, 'J' => 10, 'K' => 10, 'L' => 14, 'M' => 14, 'N' => 18] as $c => $width) {
            $ws->getColumnDimension($c)->setWidth($width);
        }
    }
}
