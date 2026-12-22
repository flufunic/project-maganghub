<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\Rrf;
use App\Models\RrfAnalysis;
use App\Services\Excel\MtcExcelHelper;
use App\Services\Excel\ReduceParetoExportService;
use App\Services\Excel\ResumeDowntimeExportService;
use App\Services\Excel\WeeklyEfisiensiExportService;
use App\Services\LaporanMesinService;
use App\Services\LaporanWeeklyService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Export Excel:
 *  - laporan()    : laporan bulanan / mingguan, susunan mengikuti Excel lama
 *                   "REDUCE PARETO PROBLEM MESIN" (lengkap dengan grafik)
 *  - penanganan() : form "Activity Reduce Line Stop" untuk satu RRF (+ 3 grafik)
 *
 * Memakai phpoffice/phpspreadsheet (cek: composer show phpoffice/phpspreadsheet).
 */
class MtcLaporanExportController extends Controller
{
    private const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    private const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** Urutan lembar zona mengikuti Excel lama: Saidan, Headrest, Sewing, Utility. */
    private const SHEET_ZONA = [
        '2'     => 'Problem Saidan',
        '1'     => 'Problem Headrest',
        '3 & 4' => 'Problem Sewing',
        '5'     => 'Problem Utility',
    ];

    /** Urutan baris di lembar GRAFIK & SPAREPART (sama seperti Excel lama). */
    private const URUT_GRAFIK = ['3 & 4' => 'Sewing', '2' => 'Saidan', '1' => 'Headrest', '5' => 'Utility'];

    private const WARNA = ['2563EB', '10B981', '8B5CF6', 'EF4444', '06B6D4', 'EC4899', '84CC16', '6366F1', '14B8A6', 'A855F7'];

    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private function izin(Request $request): void
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
    }

    /* ================================================================
     | 1. LAPORAN BULANAN / MINGGUAN
     |
     | Lembar (mengikuti Excel lama):
     |  1 Down Time Mesin SC2   : grafik downtime bulanan + grafik per zona
     |  2 Activity Perbaikan    : problem terbesar tiap bulan (+ foto)
     |  3-6 Problem <zona>      : harian per line + model problem, masing-masing ada grafik
     |  7 LIST PROBLEM INTERNAL (+ foto before/after)
     |  8 GRAFIK                : line stop per bulan + per minggu, akumulasi, grafik
     |  9 SPAREPART             : sparepart terpakai per week (qty, harga, qty akhir, tgl)
     | 10 Pareto, 11 Ringkasan  : tambahan (tidak ada di Excel lama)
     ================================================================ */

    public function laporan(
        Request $request,
        LaporanMesinService $service,
        LaporanWeeklyService $weeklyService,
        ReduceParetoExportService $paretoExport,
        WeeklyEfisiensiExportService $weeklyExport,
        ResumeDowntimeExportService $resumeExport
    ) {
        $this->izin($request);

        $sekarang = Carbon::now('Asia/Jakarta');
        $tahun    = min(2100, max(2020, (int) $request->input('tahun', $sekarang->year)));
        $bulan    = min(12, max(1, (int) $request->input('bulan', $sekarang->month)));
        $jenis    = (string) $request->input('jenis', 'reduce_pareto');

        $zona = $request->filled('zona') ? LaporanMesinService::normalZona($request->input('zona')) : null;
        if ($zona !== null && !array_key_exists($zona, LaporanMesinService::zonaDivisi())) {
            $zona = null;
        }

        $minggu = $request->filled('minggu') ? min(5, max(1, (int) $request->input('minggu'))) : null;
        $blnNama = strtoupper(self::BULAN[$bulan - 1]);

        if ($jenis === 'weekly') {
            $lantai = (int) $request->input('lantai', 1);
            $lantai = isset(LaporanWeeklyService::lantaiList()[$lantai]) ? $lantai : 1;

            $w = $weeklyService->laporan($tahun, $bulan, $lantai);
            $l = $service->laporanBulanan($tahun, $bulan);
            $zonaLantai = array_map('strval', LaporanWeeklyService::lantaiList()[$lantai]['zona'] ?? []);
            $spareparts = collect($l['sparepartMingguan'] ?? [])
                ->filter(function ($sp) use ($zonaLantai) {
                    $div = mb_strtolower((string) ($sp['divisi'] ?? ''));
                    $zonaDivisi = LaporanMesinService::zonaDivisi();
                    foreach ($zonaLantai as $zKode) {
                        $zDiv = mb_strtolower((string) ($zonaDivisi[$zKode] ?? ''));
                        if ($zDiv !== '' && str_contains($div, $zDiv)) {
                            return true;
                        }
                    }
                    return false;
                })
                ->values()
                ->all();

            $wb = $weeklyExport->build($w, $spareparts);
            $nama = sprintf(
                'WEEKLY REPORT EFFISIENSI LANTAI %d BULAN %s %d%s.xlsx',
                $lantai,
                $blnNama,
                $tahun,
                $minggu ? " WEEK {$minggu}" : ''
            );

            return MtcExcelHelper::unduh($wb, $nama);
        }

        if ($jenis === 'resume_downtime') {
            $tahunan = $service->laporanTahunan($tahun, $zona, true);
            $wb = $resumeExport->build($tahunan, $zona);
            $nama = sprintf('RESUME DOWNTIME %d%s.xlsx', $tahun, $zona ? '-Zona' . str_replace(' ', '', $zona) : '');

            return MtcExcelHelper::unduh($wb, str_replace('&', 'dan', $nama));
        }

        $l = $service->laporanBulanan($tahun, $bulan, $zona, $minggu);

        if ($jenis === 'downtime_sc2') {
            $wb = $paretoExport->build($l, $zona, $minggu, false);
            $nama = sprintf('DOWN TIME MESIN SC2 %s %d%s.xlsx', $blnNama, $tahun, $zona ? '-Zona' . str_replace(' ', '', $zona) : '');

            return MtcExcelHelper::unduh($wb, str_replace('&', 'dan', $nama));
        }

        // Default: reduce_pareto (8 sheet persis template "REDUCE PARETO PROBLEM MESIN")
        $wb = $paretoExport->build($l, $zona, $minggu, true);
        $nama = sprintf(
            'REDUCE PARETO PROBLEM MESIN %s%s %d%s.xlsx',
            $minggu ? "W{$minggu} " : '',
            $blnNama,
            $tahun,
            $zona ? '-Zona' . str_replace(' ', '', $zona) : ''
        );

        return MtcExcelHelper::unduh($wb, str_replace('&', 'dan', $nama));
    }

    /** Lembar 1: pareto downtime bulanan (tahun lalu vs tahun ini + target) dan per zona. */
    private function sheetTahunan(Worksheet $ws, array $t, ?string $zona): void
    {
        $ws->setTitle('Down Time Mesin SC2');

        $ini  = $t['tahun'];
        $lalu = $t['tahunLalu'];
        $b    = $t['bulanan'];

        $ws->setCellValue('A1', 'GRAFIK PARETO PROBLEM MESIN SC-2');
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A2', 'PT. FUJI SEAT INDONESIA');
        $ws->getStyle('A2')->getFont()->setBold(true);
        $ws->setCellValue('A3', "PERIODE BULAN JANUARI ~ DESEMBER {$ini}" . ($zona ? " | Zona {$zona}" : ' | Semua zona'));

        $this->lebar($ws, [26, 9, 9, 9, 9, 9, 9, 9, 9, 9, 9, 9, 9, 11]);

        // ① Tahun lalu vs tahun ini
        $ws->setCellValue('A5', "① Pareto Downtime Mesin {$lalu} Vs {$ini} (menit)");
        $ws->getStyle('A5')->getFont()->setBold(true)->setSize(12);

        $isi = [
            ["Tahun {$lalu}", ...$b['lalu'], null],
            ["Tahun {$ini}", ...$b['ini'], null],
        ];
        if ($b['target'] !== null) {
            $isi[] = ["TARGET {$ini}", ...$b['target'], null];
        }
        if ($b['targetLalu'] !== null) {
            $isi[] = ["TARGET {$lalu}", ...$b['targetLalu'], null];
        }

        $kepala = 24;
        $akhir  = $this->tabel($ws, $kepala, array_merge(['Tahun'], self::BLN, ['Total']), $isi);
        $this->totalKanan($ws, $kepala + 1, $akhir, 2, 13, 14);

        $batang = [
            [$this->sel(1, $kepala + 1), $this->rentang(2, $kepala + 1, 13, $kepala + 1), '94A3B8'],
            [$this->sel(1, $kepala + 2), $this->rentang(2, $kepala + 2, 13, $kepala + 2), '2563EB'],
        ];
        $garis = [];
        $baris = $kepala + 3;
        if ($b['target'] !== null) {
            $garis[] = [$this->sel(1, $baris), $this->rentang(2, $baris, 13, $baris), 'F59E0B'];
            $baris++;
        }
        if ($b['targetLalu'] !== null) {
            $garis[] = [$this->sel(1, $baris), $this->rentang(2, $baris, 13, $baris), '64748B'];
        }

        $this->grafik($ws, 'grafikTahunan', "Downtime Mesin {$lalu} vs {$ini} (menit)", $this->rentang(2, $kepala, 13, $kepala), 12, $batang, $garis, 'A6', 'N22');

        // ② Per zona
        $r = $akhir + 3;
        $ws->setCellValue("A{$r}", "② Pareto Downtime Setiap Zona {$ini} (menit)");
        $ws->getStyle("A{$r}")->getFont()->setBold(true)->setSize(12);

        $kepala2 = $r + 19;
        $isi2    = [];
        foreach ($t['zona'] as $z) {
            $isi2[] = ["Zona {$z['zona']} - {$z['divisi']}", ...$z['menit'], null];
        }
        if ($t['zonaTarget'] !== null) {
            $isi2[] = ['TARGET (rata-rata per zona)', ...$t['zonaTarget'], null];
        }

        $akhir2 = $this->tabel($ws, $kepala2, array_merge(['Zona'], self::BLN, ['Total']), $isi2);
        $this->totalKanan($ws, $kepala2 + 1, $akhir2, 2, 13, 14);

        $batang2 = [];
        foreach ($t['zona'] as $i => $z) {
            $row       = $kepala2 + 1 + $i;
            $batang2[] = [$this->sel(1, $row), $this->rentang(2, $row, 13, $row), self::WARNA[$i % count(self::WARNA)]];
        }
        $garis2 = [];
        if ($t['zonaTarget'] !== null) {
            $row      = $kepala2 + 1 + count($t['zona']);
            $garis2[] = [$this->sel(1, $row), $this->rentang(2, $row, 13, $row), 'F59E0B'];
        }

        $this->grafik($ws, 'grafikZona', "Downtime per Zona {$ini} (menit)", $this->rentang(2, $kepala2, 13, $kepala2), 12, $batang2, $garis2, 'A' . ($r + 1), 'N' . ($r + 17));
    }

    /** Lembar 2: "Activity Perbaikan Mesin" = problem dengan downtime terbesar tiap bulan. */
    private function sheetActivityPerbaikan(Worksheet $ws, array $t): void
    {
        $ws->setTitle('Activity Perbaikan');

        $ws->setCellValue('A1', "ACTIVITY PERBAIKAN MESIN {$t['tahun']}");
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A2', 'Kaizen Effisiensi / Kualitas / Project, diambil dari kejadian dengan downtime terbesar tiap bulan.');

        $isi = [];
        foreach ($t['activity'] as $i => $a) {
            $isi[] = [$i + 1, $a['menit'] . ' menit', self::BULAN[$a['bulan'] - 1] . ' ' . $t['tahun'], $a['line'], $a['problem'], $a['cause'], null, $a['counter_measure'], $a['rrf_no']];
        }

        if (!$isi) {
            $isi[] = [null, null, null, null, 'Belum ada data RRF terverifikasi pada tahun ini.', null, null, null, null];
        }

        $this->tabel($ws, 4, ['NO', 'Downtime', 'Bulan', 'Line', 'Problem', 'Cause', 'Foto', 'Countermeasure', 'Ket. (No. RRF)'], $isi);
        $this->lebar($ws, [5, 14, 18, 24, 28, 40, 16, 40, 22]);

        foreach ($t['activity'] as $i => $a) {
            $baris = 5 + $i;
            $ws->getRowDimension($baris)->setRowHeight(72);

            if ($a['foto']) {
                $this->foto($ws, Storage::disk('public')->path($a['foto']), "G{$baris}", 0, 85);
            }
        }

        $ws->freezePane('A5');
    }

    /**
     * Lembar "Problem <zona>": (1) downtime harian per line + target repair + total, dengan grafik;
     * (2) model problem per hari, dengan grafik.
     */
    private function sheetZona(Worksheet $ws, string $judul, array $z, array $l, ?int $minggu): void
    {
        $p    = $l['periode'];
        $hari = $p['hari'];

        $ws->setTitle($judul);

        $kHari1 = 3;
        $kHariN = 2 + $hari;
        $kTotal = 3 + $hari;
        $kFrek  = 4 + $hari;
        $hHari1 = Coordinate::stringFromColumnIndex($kHari1);
        $hHariN = Coordinate::stringFromColumnIndex($kHariN);
        $hTotal = Coordinate::stringFromColumnIndex($kTotal);
        $hFrek  = Coordinate::stringFromColumnIndex($kFrek);

        $ws->getColumnDimension('A')->setWidth(5);
        $ws->getColumnDimension('B')->setWidth(32);
        for ($c = $kHari1; $c <= $kHariN; $c++) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setWidth(4.6);
        }
        $ws->getColumnDimension($hTotal)->setWidth(9);
        $ws->getColumnDimension($hFrek)->setWidth(7);

        $ws->setCellValue('A1', 'GRAFIK PARETO PROBLEM MESIN ' . strtoupper($z['divisi']));
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A2', 'PT. FUJI SEAT INDONESIA');
        $ws->getStyle('A2')->getFont()->setBold(true);
        $ws->setCellValue('A3', 'BULAN ' . \strtoupper(self::BULAN[$p['bulan'] - 1]) . ' ' . $p['tahun'] . ($minggu ? " - WEEK {$minggu}" : ''));

        // Kotak tanda tangan (kosong, diisi manual)
        $mulai = max($kHari1, $kFrek - 11);
        foreach (['DIKETAHUI', 'DIKETAHUI', 'DIPERIKSA', 'DIBUAT'] as $i => $teks) {
            $a = Coordinate::stringFromColumnIndex($mulai + $i * 3);
            $b = Coordinate::stringFromColumnIndex($mulai + $i * 3 + 2);

            $ws->mergeCells("{$a}1:{$b}1");
            $ws->setCellValue("{$a}1", $teks);
            $ws->mergeCells("{$a}2:{$b}3");
            $ws->mergeCells("{$a}4:{$b}4");
        }
        $tt = Coordinate::stringFromColumnIndex($mulai) . '1:' . $hFrek . '4';
        $ws->getStyle($tt)->applyFromArray([
            'font'      => ['bold' => true, 'size' => 9],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $ws->getRowDimension(2)->setRowHeight(24);
        $ws->getRowDimension(3)->setRowHeight(24);

        // ---- 1. Daily problem mesin ----
        $ws->setCellValue('A5', '1. DAILY PROBLEM MESIN (menit)');
        $ws->getStyle('A5')->getFont()->setBold(true)->setSize(12);

        if ($z['frekuensi'] === 0) {
            $ws->setCellValue('A6', 'Belum ada data RRF terverifikasi pada periode ini.');

            return;
        }

        $kepala = 21;
        $isi    = [];
        foreach ($z['harian'] as $i => $b) {
            $isi[] = array_merge([$i + 1, $b['line']], $b['hari'], [$b['total'], $b['frekuensi']]);
        }

        $akhirData = $this->tabel($ws, $kepala, array_merge(['No', 'Line'], range(1, $hari), ['Total', 'Frek.']), $isi);
        $awalData  = $kepala + 1;
        $r         = $akhirData;

        $barisTarget = null;
        if ($z['target'] !== null) {
            $barisTarget = ++$r;
            $ws->setCellValue("B{$r}", 'TARGET REPAIR');
            $ws->fromArray($z['target'], null, "{$hHari1}{$r}");
            $ws->setCellValue("{$hTotal}{$r}", "=SUM({$hHari1}{$r}:{$hHariN}{$r})");
            $ws->getStyle("A{$r}:{$hFrek}{$r}")->applyFromArray([
                'font' => ['bold' => true, 'color' => ['argb' => 'FF92400E']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFFEF3C7']],
            ]);
        }

        $barisTotal = ++$r;
        $ws->setCellValue("B{$barisTotal}", 'TOTAL');
        $this->jumlahBawah($ws, $kHari1, $kFrek, $awalData, $akhirData, $barisTotal);

        $ws->getStyle("A{$awalData}:{$hFrek}{$barisTotal}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $ws->getStyle("{$hHari1}{$kepala}:{$hFrek}{$barisTotal}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $batang = [[$this->sel(2, $barisTotal), $this->rentang($kHari1, $barisTotal, $kHariN, $barisTotal), '2563EB']];
        $garis  = $barisTarget
            ? [[$this->sel(2, $barisTarget), $this->rentang($kHari1, $barisTarget, $kHariN, $barisTarget), 'F59E0B']]
            : [];

        $this->grafik(
            $ws,
            'harian' . md5($judul),
            'Downtime harian ' . $z['divisi'] . ' (menit)',
            $this->rentang($kHari1, $kepala, $kHariN, $kepala),
            $hari,
            $batang,
            $garis,
            'A6',
            $hHariN . '19',
            false,
            true
        );

        // ---- 2. Model problem mesin ----
        $r += 3;
        $ws->setCellValue("A{$r}", '2. MODEL PROBLEM MESIN (menit)');
        $ws->getStyle("A{$r}")->getFont()->setBold(true)->setSize(12);

        $grafikAwal = $r + 1;
        $kepala2    = $r + 18;
        $isi2       = [];
        foreach ($z['problem'] as $i => $b) {
            $isi2[] = array_merge([$i + 1, $b['problem']], $b['hari'], [$b['total'], $b['frekuensi']]);
        }

        $akhir2 = $this->tabel($ws, $kepala2, array_merge(['No', 'Problem'], range(1, $hari), ['Total', 'Frek.']), $isi2);
        $total2 = $akhir2 + 1;
        $ws->setCellValue("B{$total2}", 'TOTAL');
        $this->jumlahBawah($ws, $kHari1, $kFrek, $kepala2 + 1, $akhir2, $total2);

        $ws->getStyle('A' . ($kepala2 + 1) . ":{$hFrek}{$total2}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $ws->getStyle("{$hHari1}{$kepala2}:{$hFrek}{$total2}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        // Grafik: maksimal 8 problem teratas, ditumpuk per hari
        $batang2 = [];
        foreach (array_slice($z['problem'], 0, 8, true) as $i => $unused) {
            $row       = $kepala2 + 1 + $i;
            $batang2[] = [$this->sel(2, $row), $this->rentang($kHari1, $row, $kHariN, $row), self::WARNA[$i % count(self::WARNA)]];
        }

        $this->grafik(
            $ws,
            'problem' . md5($judul),
            'Model problem ' . $z['divisi'] . ' per hari (menit, 8 teratas)',
            $this->rentang($kHari1, $kepala2, $kHariN, $kepala2),
            $hari,
            $batang2,
            [],
            "A{$grafikAwal}",
            $hHariN . ($grafikAwal + 15),
            true,
            true
        );
    }

    /**
     * Lembar GRAFIK (sama seperti Excel lama):
     * tabel DOWN TIME & FREKUENSI = beberapa bulan terakhir + W1-W5 bulan berjalan, baris Akumulasi,
     * grafik "LINE STOP MESIN SURYA CIPTA 2" (kolom ditumpuk per divisi + garis akumulasi).
     */
    private function sheetGrafik(Worksheet $ws, array $l, ?string $zona, ?int $minggu): void
    {
        $p = $l['periode'];
        $t = $l['tahunan'];

        $ws->setTitle('GRAFIK');
        $ws->setCellValue('A1', 'LINE STOP MESIN SURYA CIPTA 2 - ' . strtoupper(self::BULAN[$p['bulan'] - 1]) . ' ' . $p['tahun']);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        // 3 bulan terakhir (di tahun yang sama) sampai bulan terpilih, lalu W1..W5 bulan terpilih
        $bulanIdx = range(max(0, $p['bulan'] - 3), $p['bulan'] - 1);
        $label    = array_map(fn ($m) => self::BLN[$m] . '/' . substr((string) $p['tahun'], -2), $bulanIdx);
        $label    = array_merge($label, ['W1', 'W2', 'W3', 'W4', 'W5']);
        $nb       = count($bulanIdx);
        $nk       = $nb + 5;

        $this->lebar($ws, array_merge([16], array_fill(0, $nk, 9)));

        $zonaMap   = collect($t['zona'])->keyBy('zona');
        $mingguMap = collect($l['mingguan'])->keyBy('zona');

        $blok = [
            ['DOWN TIME (menit)', 'menit', 3, 'LINE STOP MESIN SURYA CIPTA 2 (menit)', 'grafikLineStop', 'K2', 'U19'],
            ['FREKUENSI (kali)', 'frekuensi', 22, 'FREKUENSI LINE STOP MESIN SURYA CIPTA 2 (kali)', 'grafikLineStopFrek', 'K21', 'U38'],
        ];

        foreach ($blok as [$judul, $kunci, $barisJudul, $judulGrafik, $id, $kiri, $kanan]) {
            $ws->setCellValue("A{$barisJudul}", $judul);
            $ws->getStyle("A{$barisJudul}")->getFont()->setBold(true);

            $kepala = $barisJudul + 1;
            $isi    = [];

            foreach (self::URUT_GRAFIK as $kode => $nama) {
                $kode = (string) $kode;
                $row  = [$nama];

                foreach ($bulanIdx as $m) {
                    $row[] = ($zona !== null && $zona !== $kode) ? 0 : data_get($zonaMap->get($kode), "{$kunci}.{$m}", 0);
                }

                foreach (data_get($mingguMap->get($kode), $kunci, array_fill(0, 5, 0)) as $v) {
                    $row[] = $v;
                }

                $isi[] = $row;
            }

            $akhir = $this->tabel($ws, $kepala, array_merge(['Divisi'], $label), $isi);

            // Baris Akumulasi: bulan = jumlah semua divisi, W1..W5 = berjalan (kumulatif)
            $a = $akhir + 1;
            $ws->setCellValue("A{$a}", 'Akumulasi');

            for ($c = 2; $c <= $nk + 1; $c++) {
                $h      = Coordinate::stringFromColumnIndex($c);
                $jumlah = "SUM({$h}" . ($kepala + 1) . ":{$h}{$akhir})";

                $ws->setCellValue("{$h}{$a}", $c > $nb + 2
                    ? "={$jumlah}+" . Coordinate::stringFromColumnIndex($c - 1) . $a
                    : "={$jumlah}");
            }

            $ws->getStyle("A{$a}:" . Coordinate::stringFromColumnIndex($nk + 1) . $a)->applyFromArray([
                'font'    => ['bold' => true],
                'fill'    => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFF1F5F9']],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
            ]);
            $ws->getStyle('B' . ($kepala + 1) . ':' . Coordinate::stringFromColumnIndex($nk + 1) . $a)
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            $batang = [];
            $i      = 0;
            foreach (self::URUT_GRAFIK as $unused) {
                $row      = $kepala + 1 + $i;
                $batang[] = [$this->sel(1, $row), $this->rentang(2, $row, $nk + 1, $row), self::WARNA[$i % count(self::WARNA)]];
                $i++;
            }
            $garis = [[$this->sel(1, $a), $this->rentang(2, $a, $nk + 1, $a), 'F59E0B']];

            $this->grafik($ws, $id, $judulGrafik, $this->rentang(2, $kepala, $nk + 1, $kepala), $nk, $batang, $garis, $kiri, $kanan, true);
        }

        $ws->setCellValue('A40', 'Kolom bulan = total downtime / kejadian bulan itu. W1 = tanggal 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-28, W5 = 29 dst. Akumulasi W = berjalan.' . ($minggu ? " Filter minggu {$minggu} aktif." : ''));
    }

    /** SPAREPART YANG DIPAKAI: baris = divisi, blok per week (Part, Qty, Harga, Qty Akhir, Tgl), seperti Excel lama. */
    private function sheetSparepart(Worksheet $ws, array $l): void
    {
        $p = $l['periode'];

        $ws->setTitle('SPAREPART');
        $ws->setCellValue('A1', 'SPAREPART YANG DIPAKAI');
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);
        $ws->setCellValue('A2', 'Bulan : ' . strtoupper(self::BULAN[$p['bulan'] - 1]) . ' ' . $p['tahun']);

        $header = ['Divisi'];
        for ($w = 1; $w <= 5; $w++) {
            array_push($header, "WEEK {$w}", 'QTY', 'Harga Price', 'QTY AKHIR', 'TGL');
        }

        $per      = collect($l['sparepartMingguan'])->groupBy('divisi');
        $urut     = array_values(self::URUT_GRAFIK);
        $daftar   = array_merge($urut, $per->keys()->diff($urut)->all());
        $isi      = [];
        $adaHarga = false;

        foreach ($daftar as $divisi) {
            $g      = $per->get($divisi, collect());
            $minggu = [];
            $tinggi = 1;

            for ($w = 1; $w <= 5; $w++) {
                $minggu[$w] = $g->where('minggu', $w)->values();
                $tinggi     = max($tinggi, $minggu[$w]->count());
            }

            for ($i = 0; $i < $tinggi; $i++) {
                $row = [$divisi];

                for ($w = 1; $w <= 5; $w++) {
                    $x        = $minggu[$w]->get($i);
                    $harga    = $x['harga'] ?? null;
                    $adaHarga = $adaHarga || ($harga !== null && $harga !== '');

                    array_push(
                        $row,
                        $x ? trim($x['part_name'] . (!empty($x['model_type']) ? " ({$x['model_type']})" : '')) : null,
                        $x['qty'] ?? null,
                        ($harga !== null && $harga !== '') ? (float) $harga : null,
                        $x['qty_akhir'] ?? null,
                        $x['tgl'] ?? null
                    );
                }

                $isi[] = $row;
            }
        }

        $akhir = $this->tabel($ws, 4, $header, $isi);

        $lebar = [12];
        for ($w = 1; $w <= 5; $w++) {
            array_push($lebar, 30, 6, 14, 11, 11);
            $h = Coordinate::stringFromColumnIndex(4 + ($w - 1) * 5);
            $ws->getStyle("{$h}5:{$h}{$akhir}")->getNumberFormat()->setFormatCode('"Rp" #,##0');
        }
        $this->lebar($ws, $lebar);

        if (!$adaHarga) {
            $ws->setCellValue('A3', 'Harga & Qty Akhir kosong: data sparepart di RRF belum punya kolom harga / qty_akhir.');
            $ws->getStyle('A3')->getFont()->setItalic(true)->getColor()->setARGB('FF92400E');
        }

        $ws->freezePane('B5');
    }

    /** Kolom mengikuti sheet "LIST PROBLEM INTERNAL" di Excel lama, ditambah foto before/after. */
    private function sheetListProblem(Worksheet $ws, array $l): void
    {
        $ws->setTitle('LIST PROBLEM INTERNAL');

        $isi = [];
        foreach ($l['listProblem'] as $a) {
            $isi[] = [
                $a['no'], $a['tanggal'], $a['pic'], $a['line'], $a['model'], $a['shift'], $a['problem'], $a['divisi'],
                $a['jenis_problem'], $a['faktor'], $a['kategori_4m'],
                $a['pic_followup'], $a['temporary_action'],
                $a['why_1'], $a['why_2'], $a['why_3'], $a['why_4'], $a['why_5'], $a['root_cause'],
                $a['counter_measure'],
                $a['target_selesai'], $a['hasil'],
                null, null,
            ];
        }

        $this->tabel($ws, 1, [
            'No', 'Tanggal', 'PIC', 'Line (Part Name)', 'Model', 'Shift', 'Problem', 'Divisi', 'Baru/Berulang', 'Faktor', '4M + 1E',
            'PIC Follow Up', 'Temporary Action', 'Why 1', 'Why 2', 'Why 3', 'Why 4', 'Why 5', 'Cause', 'Counter Measure (5W+1H)',
            'Target Selesai', 'Hasil', 'Foto Before', 'Foto After',
        ], $isi);

        $this->lebar($ws, [5, 17, 14, 26, 9, 10, 24, 12, 13, 11, 12, 16, 30, 28, 28, 28, 24, 24, 30, 44, 13, 14, 24, 24]);

        foreach ($l['listProblem'] as $i => $a) {
            $baris = 2 + $i;
            $ws->getRowDimension($baris)->setRowHeight(90);

            foreach (['before' => 'W', 'after' => 'X'] as $tipe => $kolom) {
                $f = collect($a['photos'])->firstWhere('tipe', $tipe);

                if ($f) {
                    $this->foto($ws, Storage::disk('public')->path($f['path']), "{$kolom}{$baris}", 0, 85);
                }
            }
        }

        $ws->freezePane('A2');
    }

    private function sheetPareto(Worksheet $ws, array $l): void
    {
        $ws->setTitle('Pareto');

        $this->lebar($ws, [36, 18, 18, 14, 3]);

        $ws->setCellValue('A1', 'Pareto problem, urut berdasarkan downtime');
        $ws->getStyle('A1')->getFont()->setBold(true);
        $akhir = $this->tabel(
            $ws,
            2,
            ['Problem', 'Downtime (menit)', 'Kejadian', 'Kumulatif %'],
            array_map(fn ($p) => [$p['problem'], $p['menit'], $p['frekuensi'], $p['kumulatif']], $l['paretoMenit'])
        );
        $this->grafikPareto($ws, 'paretoMenit', 'Pareto problem berdasarkan downtime (menit, 10 teratas)', 2, 3, count($l['paretoMenit']), 'F2', 'Q19');

        $baris = $akhir + 3;
        $ws->setCellValue("A{$baris}", 'Pareto problem, urut berdasarkan frekuensi');
        $ws->getStyle("A{$baris}")->getFont()->setBold(true);
        $this->tabel(
            $ws,
            $baris + 1,
            ['Problem', 'Downtime (menit)', 'Kejadian', 'Kumulatif %'],
            array_map(fn ($p) => [$p['problem'], $p['menit'], $p['frekuensi'], $p['kumulatif']], $l['paretoFrekuensi'])
        );
        $this->grafikPareto($ws, 'paretoFrekuensi', 'Pareto problem berdasarkan frekuensi (kali, 10 teratas)', 3, $baris + 2, count($l['paretoFrekuensi']), "F{$baris}", 'Q' . ($baris + 17), $baris + 1);
    }

    /** Grafik batang pareto (kumulatif % ada di tabel; PhpSpreadsheet tidak mendukung sumbu kedua). */
    private function grafikPareto(Worksheet $ws, string $id, string $judul, int $kolNilai, int $barisAwal, int $jumlah, string $kiri, string $kanan, int $barisKepala = 2): void
    {
        if ($jumlah === 0) {
            return;
        }

        $n     = min(10, $jumlah);
        $akhir = $barisAwal + $n - 1;

        $this->grafik(
            $ws,
            $id,
            $judul,
            $this->rentang(1, $barisAwal, 1, $akhir),
            $n,
            [[$this->sel($kolNilai, $barisKepala), $this->rentang($kolNilai, $barisAwal, $kolNilai, $akhir), '2563EB']],
            [],
            $kiri,
            $kanan
        );
    }

    private function sheetRingkasan(Worksheet $ws, array $l, ?string $zona, ?int $minggu): void
    {
        $p = $l['periode'];
        $r = $l['ringkasan'];

        $ws->setTitle('Ringkasan');
        $ws->setCellValue('A1', 'LAPORAN PROBLEM MESIN - ' . strtoupper(self::BULAN[$p['bulan'] - 1]) . ' ' . $p['tahun'] . ($minggu ? " - WEEK {$minggu}" : ''));
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A2', ($zona ? "Zona {$zona}" : 'Semua zona') . ' | dari RRF terverifikasi');

        $ws->fromArray([
            ['Total downtime (menit)', $r['menit']],
            ['Jumlah kejadian', $r['frekuensi']],
            ['Rata-rata per kejadian (menit)', $r['rata_menit']],
            ['Mesin bermasalah (unit)', $r['mesin']],
            ['RRF belum terpetakan ke zona', $r['tanpa_zona']],
        ], null, 'A4');
        $ws->getStyle('A4:A8')->getFont()->setBold(true);

        $ws->setCellValue('A10', 'Per zona');
        $ws->getStyle('A10')->getFont()->setBold(true);
        $akhir = $this->tabel(
            $ws,
            11,
            ['Zona', 'Divisi', 'Downtime (menit)', 'Kejadian', 'Target (menit)'],
            array_map(fn ($z) => [$z['zona'], $z['divisi'], $z['menit'], $z['frekuensi'], $z['target'] ?? null], $l['perZona'])
        );

        $ws->setCellValue('A' . ($akhir + 2), 'RRF yang belum terpetakan ke zona tidak muncul di lembar "Problem <zona>", tetapi tetap ada di LIST PROBLEM INTERNAL.');

        $ws->getColumnDimension('A')->setWidth(34);
        foreach (['B', 'C', 'D', 'E', 'F', 'G'] as $c) {
            $ws->getColumnDimension($c)->setWidth(18);
        }
    }

    /* ================================================================
     | 2. REPORT PENANGANAN (satu RRF)
     ================================================================ */

    public function penanganan(Request $request, Rrf $rrf, LaporanMesinService $service)
    {
        $this->izin($request);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $x = RrfAnalysis::where('rrf_id', $rrf->id)->first();

        if (!$x) {
            return back()->with('error', 'Isi dan simpan analisa dulu sebelum export Report Penanganan.');
        }

        $rrf->load(['mtcRepair', 'photos', 'approvals.user:id,name']);

        $repair = $rrf->mtcRepair;
        $raw    = $repair?->getRawOriginal('req_start_at');
        $mulai  = $raw ? Carbon::parse($raw, 'UTC')->setTimezone('Asia/Jakarta') : null;
        $menit  = $rrf->downtime_detik !== null ? intdiv((int) $rrf->downtime_detik, 60) : null;

        $supervisor = $rrf->approvals->where('status', 'disetujui')->sortBy('id')->last()?->user?->name;

        $wb = new Spreadsheet();
        $ws = $wb->getActiveSheet();
        $ws->setTitle('Report Penanganan');

        foreach (['A' => 14, 'B' => 30, 'C' => 16, 'D' => 18, 'E' => 16, 'F' => 30, 'G' => 18, 'H' => 18] as $c => $w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }

        // ---- Kop ----
        $ws->mergeCells('A1:C2');
        $ws->setCellValue('A1', 'PT. Fuji Seat Indonesia');
        $ws->mergeCells('D1:E2');
        $ws->setCellValue('D1', 'ACTIVITY REDUCE LINE STOP');
        $ws->fromArray([['Approved', 'Checked', 'Prepared'], ['Manager', 'Supervisor', 'Foreman']], null, 'F1');
        $ws->setCellValue('G3', $supervisor);
        $ws->setCellValue('H3', $rrf->pic_nama);
        $ws->getRowDimension(3)->setRowHeight(36);
        $ws->getStyle('A1:H3')->applyFromArray([
            'font'      => ['bold' => true],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
        $ws->getStyle('A1')->getFont()->setSize(12);
        $ws->getStyle('D1')->getFont()->setSize(13);

        // ---- Identitas ----
        $ws->fromArray([
            ['Line', $repair?->location, 'PIC', $rrf->pic_nama, 'Bulan', $mulai ? strtoupper(self::BULAN[$mulai->month - 1]) . ' ' . $mulai->year : null, 'Minggu', $mulai ? (int) ceil($mulai->day / 7) : null],
            ['Mesin', trim(($repair?->machine ?? '') . ' ' . ($repair?->machine_no ?? '')), 'Tanggal', $mulai?->format('d/m/Y H:i'), 'Downtime', $menit !== null ? "{$menit} menit" : null, 'Shift', $rrf->shift_kerja],
        ], null, 'A5');
        $ws->getStyle('A5:H6')->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        foreach (['A5:A6', 'C5:C6', 'E5:E6', 'G5:G6'] as $kolomLabel) {
            $ws->getStyle($kolomLabel)->getFont()->setBold(true);
        }
        $ws->getStyle('A5:H6')->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

        // ---- 1. Problem ----
        $r = 8;
        $this->pita($ws, $r, '1. PROBLEM');
        $this->blok($ws, ++$r, 'Problem', $repair?->problem);
        $this->blok($ws, ++$r, 'Request activity', $repair?->request_activity);

        // ---- 2. Analisa 4M ----
        $r += 2;
        $this->pita($ws, $r, '2. ANALISA 4M (STANDARD vs ACTUAL)');

        $cek = collect($x->cek_4m ?? []);
        $isi = $cek->map(fn ($c) => [$this->label($c['kategori'] ?? null), $c['potensi'] ?? null, $c['std'] ?? null, $c['act'] ?? null, $c['hasil'] ?? null])->all();

        if (!$isi) {
            $isi = [[null, 'Belum diisi', null, null, null]];
        }

        $r = $this->tabel($ws, $r + 1, ['4M', 'Potensi Problem', 'Std', 'Act', 'Genba Result'], $isi);

        // ---- 3. Why ----
        $r += 2;
        $this->pita($ws, $r, '3. ANALISA WHY');
        foreach ([1, 2, 3, 4, 5] as $n) {
            $this->blok($ws, ++$r, "Why {$n}", $x->{"why_{$n}"});
        }
        $this->blok($ws, ++$r, 'Akar masalah', $x->root_cause);
        $this->blok($ws, ++$r, 'Jenis / faktor / 4M', implode(' / ', array_filter([$this->label($x->jenis_problem), $this->label($x->faktor), $this->label($x->kategori_4m)])));

        // ---- 4. Counter measure ----
        $r += 2;
        $this->pita($ws, $r, '4. COUNTER MEASURE (5W + 1H)');
        $this->blok($ws, ++$r, 'What', $x->cm_what);
        $this->blok($ws, ++$r, 'When', $x->cm_when);
        $this->blok($ws, ++$r, 'Where', $x->cm_where);
        $this->blok($ws, ++$r, 'Who', $x->cm_who);
        $this->blok($ws, ++$r, 'Why', $x->cm_why);
        $this->blok($ws, ++$r, 'How', $x->cm_how);
        $this->blok($ws, ++$r, 'Temporary action', $x->temporary_action);
        $this->blok($ws, ++$r, 'Penanggulangan (RRF)', $rrf->counter_measure);

        // ---- 5. Evaluasi ----
        $r += 2;
        $this->pita($ws, $r, '5. EVALUASI');
        $this->blok($ws, ++$r, 'Evaluasi', $x->evaluasi);
        $this->blok($ws, ++$r, 'Hasil', $this->label($x->hasil));
        $this->blok($ws, ++$r, 'PIC follow up', $x->pic_followup);
        $this->blok($ws, ++$r, 'Target selesai', $x->target_selesai?->format('d/m/Y'));

        // ---- 6. Grafik (Monthly / Weekly / Pareto harian) ----
        $r += 2;
        $this->pita($ws, $r, '6. GRAFIK (1. Monthly | 2. Weekly | 3. Pareto harian)');
        $r = $this->grafikPenanganan($ws, $r + 1, $mulai, $rrf->id, $service);

        // ---- Foto ----
        $r += 2;
        $this->pita($ws, $r, 'FOTO PROBLEM');
        $r++;
        $ws->mergeCells("A{$r}:D{$r}");
        $ws->setCellValue("A{$r}", 'Before');
        $ws->mergeCells("E{$r}:H{$r}");
        $ws->setCellValue("E{$r}", 'After');
        $ws->getStyle("A{$r}:H{$r}")->getFont()->setBold(true);

        foreach (['before' => 'A', 'after' => 'E'] as $tipe => $kolom) {
            foreach ($rrf->photos->where('tipe', $tipe)->take(2)->values() as $i => $foto) {
                $this->foto($ws, Storage::disk('public')->path($foto->file_path), $kolom . ($r + 1), $i * 190);
            }
        }

        $ws->getStyle('A' . ($r + 1) . ':H' . ($r + 9))->getBorders()->getOutline()->setBorderStyle(Border::BORDER_THIN);

        $ws->getPageSetup()->setOrientation('portrait')->setFitToWidth(1)->setFitToHeight(0);
        $ws->getSheetView()->setZoomScale(90);

        return $this->unduh($wb, 'Report-Penanganan-' . ($rrf->rrf_no ?? $rrf->id) . '.xlsx');
    }

    /**
     * 3 grafik di Report Penanganan, untuk zona tempat RRF ini berada.
     * Tabel sumber grafik ditaruh di kolom K ke kanan (di luar area cetak).
     * Mengembalikan nomor baris berikutnya yang kosong.
     */
    private function grafikPenanganan(Worksheet $ws, int $baris, ?Carbon $mulai, int $rrfId, LaporanMesinService $service): int
    {
        if (!$mulai) {
            return $baris;
        }

        $tahun = $mulai->year;
        $bulan = $mulai->month;

        $semua  = $service->laporanBulanan($tahun, $bulan);
        $divisi = collect($semua['activity'])->firstWhere('rrf_id', $rrfId)['divisi'] ?? null;
        $kode   = $divisi ? array_search($divisi, LaporanMesinService::zonaDivisi(), true) : false;
        $zona   = $kode === false ? null : (string) $kode;
        $l      = $zona !== null ? $service->laporanBulanan($tahun, $bulan, $zona) : $semua;
        $nama   = $zona !== null ? "Zona {$zona} - {$divisi}" : 'Semua zona';

        $ini  = $l['tahunan']['tahun'];
        $lalu = $l['tahunan']['tahunLalu'];
        $b    = $l['tahunan']['bulanan'];

        // ---- 1. Monthly: tahun lalu vs tahun ini (+ target) ----
        $ws->setCellValue("K{$baris}", "Data grafik 1 - {$nama}");
        $h1 = $baris + 1;
        $ws->fromArray(array_merge(['Tahun'], self::BLN), null, "K{$h1}");
        $ws->fromArray(array_merge(["Tahun {$lalu}"], $b['lalu']), null, 'K' . ($h1 + 1));
        $ws->fromArray(array_merge(["Tahun {$ini}"], $b['ini']), null, 'K' . ($h1 + 2));

        $batang = [
            [$this->sel(11, $h1 + 1), $this->rentang(12, $h1 + 1, 23, $h1 + 1), '94A3B8'],
            [$this->sel(11, $h1 + 2), $this->rentang(12, $h1 + 2, 23, $h1 + 2), '2563EB'],
        ];
        $garis = [];

        if ($b['target'] !== null) {
            $ws->fromArray(array_merge(["Target {$ini}"], $b['target']), null, 'K' . ($h1 + 3));
            $garis[] = [$this->sel(11, $h1 + 3), $this->rentang(12, $h1 + 3, 23, $h1 + 3), 'F59E0B'];
        }

        $this->grafik($ws, 'pnMonthly', "1. Monthly - Downtime {$lalu} vs {$ini} ({$nama}, menit)", $this->rentang(12, $h1, 23, $h1), 12, $batang, $garis, "A{$baris}", 'H' . ($baris + 15));

        // ---- 2. Weekly: downtime per minggu per divisi ----
        $b2 = $baris + 17;
        $ws->setCellValue("K{$b2}", "Data grafik 2 - {$nama}");
        $h2 = $b2 + 1;
        $ws->fromArray(['Divisi', 'W1', 'W2', 'W3', 'W4', 'W5'], null, "K{$h2}");

        $batang2 = [];
        foreach ($l['mingguan'] as $i => $m) {
            $row = $h2 + 1 + $i;
            $ws->fromArray(array_merge([$m['divisi']], $m['menit']), null, "K{$row}");
            $batang2[] = [$this->sel(11, $row), $this->rentang(12, $row, 16, $row), self::WARNA[$i % count(self::WARNA)]];
        }

        $this->grafik($ws, 'pnWeekly', "2. Weekly - Downtime per minggu ({$nama}, menit)", $this->rentang(12, $h2, 16, $h2), 5, $batang2, [], 'A' . ($baris + 17), 'H' . ($baris + 32));

        // ---- 3. Pareto harian: downtime per hari + target ----
        $b3   = $baris + 34;
        $hari = $l['periode']['hari'];
        $ws->setCellValue("K{$b3}", "Data grafik 3 - {$nama}");
        $h3 = $b3 + 1;
        $ws->fromArray(array_merge(['Hari'], range(1, $hari)), null, "K{$h3}");
        $ws->fromArray(array_merge(['Downtime'], $l['harian']['total']), null, 'K' . ($h3 + 1));

        $batang3 = [[$this->sel(11, $h3 + 1), $this->rentang(12, $h3 + 1, 11 + $hari, $h3 + 1), '2563EB']];
        $garis3  = [];

        if (!empty($l['target']['ada'])) {
            $ws->fromArray(array_merge(['Target'], $l['target']['hari']), null, 'K' . ($h3 + 2));
            $garis3[] = [$this->sel(11, $h3 + 2), $this->rentang(12, $h3 + 2, 11 + $hari, $h3 + 2), 'F59E0B'];
        }

        $this->grafik($ws, 'pnHarian', "3. Pareto harian - Downtime {$nama} (menit)", $this->rentang(12, $h3, 11 + $hari, $h3), $hari, $batang3, $garis3, 'A' . ($baris + 34), 'H' . ($baris + 49), false, true);

        return $baris + 51;
    }

    /* ================================================================
     | PEMBANTU
     ================================================================ */

    private function unduh(Spreadsheet $wb, string $nama)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lap');

        try {
            $writer = new Xlsx($wb);
            $writer->setIncludeCharts(true);   // tanpa baris ini grafik TIDAK ikut tersimpan
            $writer->save($tmp);
        } catch (\Throwable $e) {
            // Kalau grafik gagal dibuat, simpan tanpa grafik supaya tabelnya tetap bisa diunduh.
            report($e);

            $writer = new Xlsx($wb);
            $writer->setIncludeCharts(false);
            $writer->save($tmp);
        }

        return response()->download($tmp, $nama, ['Content-Type' => self::XLSX])->deleteFileAfterSend(true);
    }

    /** Tulis header + isi mulai baris $baris, kembalikan nomor baris terakhir. */
    private function tabel(Worksheet $ws, int $baris, array $header, array $isi): int
    {
        $akhirKolom = Coordinate::stringFromColumnIndex(count($header));

        $ws->fromArray($header, null, "A{$baris}");

        $ws->getStyle("A{$baris}:{$akhirKolom}{$baris}")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FF0B1A4D']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
        ]);

        foreach (array_values($isi) as $i => $row) {
            $ws->fromArray(array_map([$this, 'aman'], array_values($row)), null, 'A' . ($baris + 1 + $i));
        }

        $akhir = $baris + count($isi);

        $ws->getStyle("A{$baris}:{$akhirKolom}{$akhir}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        if ($akhir > $baris) {
            $ws->getStyle('A' . ($baris + 1) . ":{$akhirKolom}{$akhir}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        }

        return $akhir;
    }

    /** Teks yang diawali "=" dicegah menjadi rumus Excel. */
    private function aman($nilai)
    {
        return is_string($nilai) && str_starts_with($nilai, '=') ? ' ' . $nilai : $nilai;
    }

    private function lebar(Worksheet $ws, array $lebar): void
    {
        foreach ($lebar as $i => $w) {
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($w);
        }
    }

    /** Sel absolut, mis. sel(2, 24) => $B$24. */
    private function sel(int $kolom, int $baris): string
    {
        return '$' . Coordinate::stringFromColumnIndex($kolom) . '$' . $baris;
    }

    /** Rentang absolut, mis. rentang(2, 24, 13, 24) => $B$24:$M$24. */
    private function rentang(int $k1, int $b1, int $k2, int $b2): string
    {
        return $this->sel($k1, $b1) . ':' . $this->sel($k2, $b2);
    }

    /** Kolom "Total" di kanan tiap baris: =SUM(kolAwal..kolAkhir). */
    private function totalKanan(Worksheet $ws, int $barisAwal, int $barisAkhir, int $kolAwal, int $kolAkhir, int $kolTotal): void
    {
        $a = Coordinate::stringFromColumnIndex($kolAwal);
        $b = Coordinate::stringFromColumnIndex($kolAkhir);
        $t = Coordinate::stringFromColumnIndex($kolTotal);

        for ($r = $barisAwal; $r <= $barisAkhir; $r++) {
            $ws->setCellValue("{$t}{$r}", "=SUM({$a}{$r}:{$b}{$r})");
            $ws->getStyle("{$t}{$r}")->getFont()->setBold(true);
        }
    }

    /** Baris TOTAL di bawah tabel: =SUM tiap kolom dari kolAwal sampai kolAkhir. */
    private function jumlahBawah(Worksheet $ws, int $kolAwal, int $kolAkhir, int $barisAwal, int $barisAkhir, int $barisTotal): void
    {
        for ($c = $kolAwal; $c <= $kolAkhir; $c++) {
            $h = Coordinate::stringFromColumnIndex($c);
            $ws->setCellValue("{$h}{$barisTotal}", "=SUM({$h}{$barisAwal}:{$h}{$barisAkhir})");
        }

        $ws->getStyle("A{$barisTotal}:" . Coordinate::stringFromColumnIndex($kolAkhir) . $barisTotal)->getFont()->setBold(true);
        $ws->getStyle("A{$barisTotal}:" . Coordinate::stringFromColumnIndex($kolAkhir) . $barisTotal)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB('FFF1F5F9');
    }

    private function ref(Worksheet $ws, string $rentang): string
    {
        return "'" . str_replace("'", "''", $ws->getTitle()) . "'!" . $rentang;
    }

    /**
     * Grafik kolom (+ garis) native Excel.
     *
     * @param array  $batang   [[sel label, rentang nilai, warna hex], ...]
     * @param array  $garis    sama seperti $batang, digambar sebagai garis
     * @param string $kategori rentang label sumbu X
     * @param int    $jumlah   banyak titik per seri
     * @param bool   $tumpuk   true = kolom ditumpuk
     * @param bool   $numerik  true bila label sumbu X berupa angka (mis. tanggal 1..31)
     */
    private function grafik(Worksheet $ws, string $id, string $judul, string $kategori, int $jumlah, array $batang, array $garis, string $kiri, string $kanan, bool $tumpuk = false, bool $numerik = false): void
    {
        if (!$batang && !$garis) {
            return;
        }

        $tipeKat = $numerik ? DataSeriesValues::DATASERIES_TYPE_NUMBER : DataSeriesValues::DATASERIES_TYPE_STRING;

        $susun = function (array $daftar, bool $garisan) use ($ws, $kategori, $jumlah, $tipeKat) {
            $label = [];
            $kat   = [];
            $nilai = [];

            foreach ($daftar as [$sel, $rentang, $warna]) {
                $label[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, $this->ref($ws, $sel), null, 1);
                $kat[]   = new DataSeriesValues($tipeKat, $this->ref($ws, $kategori), null, $jumlah);

                $v = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, $this->ref($ws, $rentang), null, $jumlah);

                if ($garisan && method_exists($v, 'setLineColorProperties')) {
                    $v->setLineColorProperties($warna);
                } else {
                    $v->setFillColor($warna);
                }

                $nilai[] = $v;
            }

            return [$label, $kat, $nilai];
        };

        $seri = [];

        if ($batang) {
            [$label, $kat, $nilai] = $susun($batang, false);

            $s = new DataSeries(
                DataSeries::TYPE_BARCHART,
                $tumpuk ? DataSeries::GROUPING_STACKED : DataSeries::GROUPING_CLUSTERED,
                range(0, count($nilai) - 1),
                $label,
                $kat,
                $nilai
            );
            $s->setPlotDirection(DataSeries::DIRECTION_COL);
            $seri[] = $s;
        }

        if ($garis) {
            [$label, $kat, $nilai] = $susun($garis, true);

            $s = new DataSeries(
                DataSeries::TYPE_LINECHART,
                DataSeries::GROUPING_STANDARD,
                range(count($batang), count($batang) + count($nilai) - 1),
                $label,
                $kat,
                $nilai
            );
            $s->setSmoothLine(false);
            $seri[] = $s;
        }

        $chart = new Chart(
            $id,
            new Title($judul),
            new Legend(Legend::POSITION_BOTTOM, null, false),
            new PlotArea(null, $seri),
            true,
            'gap'
        );
        $chart->setTopLeftPosition($kiri);
        $chart->setBottomRightPosition($kanan);

        $ws->addChart($chart);
    }

    private function pita(Worksheet $ws, int $baris, string $teks): void
    {
        $ws->mergeCells("A{$baris}:H{$baris}");
        $ws->setCellValue("A{$baris}", $teks);
        $ws->getStyle("A{$baris}:H{$baris}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFDBEAFE']],
        ]);
    }

    /** Label di kolom A, isi (teks panjang) digabung di B:H. */
    private function blok(Worksheet $ws, int $baris, string $label, ?string $teks): void
    {
        $teks = $teks ?? '';

        $ws->setCellValue("A{$baris}", $label);
        $ws->getStyle("A{$baris}")->getFont()->setBold(true);
        $ws->mergeCells("B{$baris}:H{$baris}");
        $ws->setCellValue("B{$baris}", (string) $this->aman($teks));
        $ws->getStyle("A{$baris}:H{$baris}")->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $ws->getStyle("A{$baris}:H{$baris}")->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        $baris2 = max(1, substr_count($teks, "\n") + (int) ceil(mb_strlen($teks) / 105));
        $ws->getRowDimension($baris)->setRowHeight(max(18, $baris2 * 15));
    }

    private function foto(Worksheet $ws, string $path, string $sel, int $offsetX = 0, int $tinggi = 120): void
    {
        if (!is_file($path)) {
            return;
        }

        try {
            $d = new Drawing();
            $d->setPath($path);
            $d->setHeight($tinggi);
            $d->setCoordinates($sel);
            $d->setOffsetX($offsetX + 4);
            $d->setOffsetY(4);
            $d->setWorksheet($ws);
        } catch (\Throwable $e) {
            report($e);   // foto gagal dimuat tidak membatalkan export
        }
    }

    private function label(?string $nilai): ?string
    {
        return $nilai ? ucfirst(str_replace('_', ' ', $nilai)) : null;
    }
}