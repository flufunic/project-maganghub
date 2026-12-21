<?php

namespace App\Services\Excel;

use App\Models\RrfAnalysis;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Export Excel format "RESUME DOWNTIME <TAHUN>.xlsx" persis seperti template di Google Drive:
 *  - Sheet "Down Time Mesin SC2"
 *  - Sheet per bulan ("Jan", "Feb", ...) berisi "PROBLEM ANALYSIS DAN COUNTERMEASURE REPORT NG INTERNAL"
 */
class ResumeDowntimeExportService
{
    public function __construct(private ReduceParetoExportService $pareto)
    {
    }

    public function build(array $tahunan, ?string $zona = null): Spreadsheet
    {
        $wb = new Spreadsheet();

        $this->pareto->sheetTahunan($wb->getActiveSheet(), $tahunan, $zona);

        $activities = collect($tahunan['activity'] ?? [])->keyBy('bulan');
        $analyses = RrfAnalysis::whereIn('rrf_id', $activities->pluck('rrf_id')->filter())->get()->keyBy('rrf_id');

        foreach (MtcExcelHelper::BLN as $idx => $namaBln) {
            $bulan = $idx + 1;
            $a = $activities->get($bulan);
            if (!$a) {
                continue;
            }
            $rid = $a['rrf_id'] ?? null;
            $x = $rid ? $analyses->get($rid) : null;
            $this->sheetBulan($wb->createSheet(), $namaBln, $a, $x);
        }

        $wb->setActiveSheetIndex(0);

        return $wb;
    }

    private function sheetBulan(Worksheet $ws, string $namaBln, array $a, ?RrfAnalysis $x): void
    {
        $ws->setTitle($namaBln);

        $ws->mergeCells('E3:H4');
        $ws->setCellValue('E3', 'PT. FUJI SEAT INDONESIA');
        $ws->mergeCells('I3:CE4');
        $ws->setCellValue('I3', 'PROBLEM ANALYSIS DAN COUNTERMEASURE REPORT NG INTERNAL');
        $ws->getStyle('E3:CE4')->applyFromArray([
            'font'      => ['bold' => true, 'size' => 13],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);

        foreach ([
            [5, 'NO NG INTERNAL', $a['rrf_no'] ?? '-', 'PROBLEM', $a['problem'] ?? '-'],
            [6, 'TANGGAL', $a['tanggal'] ?? '-', 'PART NAME', $a['line'] ?? '-'],
            [7, 'CUSTOMER', $a['divisi'] ?? '-', 'PART NO.', ''],
        ] as [$r, $lbl1, $val1, $lbl2, $val2]) {
            $ws->mergeCells("B{$r}:H{$r}");
            $ws->setCellValue("B{$r}", $lbl1);
            $ws->setCellValue("I{$r}", ':');
            $ws->mergeCells("J{$r}:T{$r}");
            $ws->setCellValue("J{$r}", MtcExcelHelper::aman($val1));
            $ws->mergeCells("U{$r}:AA{$r}");
            $ws->setCellValue("U{$r}", $lbl2);
            $ws->setCellValue("AB{$r}", ':');
            $ws->mergeCells("AC{$r}:BV{$r}");
            $ws->setCellValue("AC{$r}", MtcExcelHelper::aman($val2));
        }
        MtcExcelHelper::borderTipis($ws, 'B5:BV7');

        // 1. Analisa Masalah / Foto Problem
        $ws->mergeCells('B9:Q9');
        $ws->setCellValue('B9', '1. Analisa Masalah/Ilustrasi/Foto Problem');
        $ws->getStyle('B9')->getFont()->setBold(true);
        $ws->mergeCells('B11:Q36');
        $ws->setCellValue('B11', MtcExcelHelper::aman($a['cause'] ?? ''));
        if (!empty($a['foto'])) {
            $relPath = preg_replace('#^/storage/#', '', (string) $a['foto']);
            MtcExcelHelper::foto($ws, Storage::disk('public')->path($relPath), 'C15', 4, 140);
        }
        MtcExcelHelper::borderTipis($ws, 'B11:Q36');

        // 2. Potensi Penyebab Masalah
        $ws->mergeCells('S9:AJ9');
        $ws->setCellValue('S9', '2.Potensi Penyebab Masalah ');
        $ws->getStyle('S9')->getFont()->setBold(true);

        $ws->mergeCells('R11:V12');
        $ws->setCellValue('R11', '4M');
        $ws->mergeCells('W11:X12');
        $ws->setCellValue('W11', 'NO');
        $ws->mergeCells('Y11:AD12');
        $ws->setCellValue('Y11', 'POTENSI PENYEBAB');
        $ws->mergeCells('AE11:AJ12');
        $ws->setCellValue('AE11', 'Standart ');
        MtcExcelHelper::headerStyle($ws, 'R11:AJ12');

        $ws->mergeCells('R13:V18');
        $ws->setCellValue('R13', 'MAN ');
        $ws->mergeCells('R19:V24');
        $ws->setCellValue('R19', 'MACHINE ');
        $ws->mergeCells('R25:V30');
        $ws->setCellValue('R25', 'METHODE ');
        $ws->mergeCells('R31:V36');
        $ws->setCellValue('R31', 'MATERIAL ');

        $cek = collect($x?->cek_4m ?? []);
        for ($i = 0; $i < 7; $i++) {
            $r = 13 + $i * 2;
            $item = $cek->get($i);
            $ws->mergeCells("W{$r}:X" . ($r + 1));
            $ws->setCellValue("W{$r}", $i + 1);
            $ws->mergeCells("Y{$r}:AD" . ($r + 1));
            $ws->setCellValue("Y{$r}", $item['potensi'] ?? ($i === 0 ? 'Tidak Ada Potensi' : ''));
            $ws->mergeCells("AE{$r}:AJ" . ($r + 1));
            $ws->setCellValue("AE{$r}", $item['std'] ?? '');
        }
        MtcExcelHelper::borderTipis($ws, 'R11:AJ36');

        // 4. Countermeasure
        $ws->setCellValue('B38', '4. Countermeasure');
        $ws->getStyle('B38')->getFont()->setBold(true);
        $ws->mergeCells('C40:M40');
        $ws->setCellValue('C40', '4.1 Tempory Action');
        $ws->mergeCells('N40:AU40');
        $ws->setCellValue('N40', '4.2 Corrective Action');
        MtcExcelHelper::headerStyle($ws, 'C40:AU40');

        $ws->mergeCells('C41:M56');
        $ws->setCellValue('C41', MtcExcelHelper::aman($x?->temporary_action ?? ''));
        $ws->mergeCells('N41:AU56');
        $ws->setCellValue('N41', MtcExcelHelper::aman($a['counter_measure'] ?? ''));
        MtcExcelHelper::borderTipis($ws, 'C41:AU56');
        $ws->getStyle('B11:AU56')->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
    }
}
