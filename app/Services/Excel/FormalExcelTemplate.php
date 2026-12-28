<?php

namespace App\Services\Excel;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Helper template formal (mengikuti standar FM-003 FJI-PD-46) untuk seluruh export Excel:
 * - Kop dokumen 5 baris: Logo | Judul + Subjudul | Kotak Kontrol Dokumen (No. Dokumen, Tgl. Terbit, Tgl. Revisi, Revisi, Halaman)
 * - Footer formal: Tabel Riwayat Revisi (kiri) + Blok Pengesahan Approved (Manager), Checked (Supervisor), Issued (Foreman) (kanan)
 */
class FormalExcelTemplate
{
    private const FONT_NAME = 'Calibri';
    private const COLOR_BLACK = 'FF000000';
    private const FILL_HEADER = 'FFF2F2F2';
    private const FILL_WHITE = 'FFFFFFFF';

    /**
     * Gambar kop dokumen formal 5 baris pada baris 1..5 (atau mulai dari $startRow).
     * Mengembalikan nomor baris berikutnya setelah kop (dan 1 baris spasi jika $addSpacer = true).
     */
    public static function applyHeader(
        Worksheet $sheet,
        int $lastColIndex,
        array $opts = [],
        int $startRow = 1,
        bool $addSpacer = true
    ): int {
        $lastColIndex = max(8, $lastColIndex);
        $r1 = $startRow;
        $r5 = $startRow + 4;

        // Tentukan pembagian kolom:
        // Kiri (Logo): 1..$logoEnd
        // Kanan (Doc Control): $docLblStart..$docValEnd (= $lastColIndex)
        // Tengah (Judul): ($logoEnd+1)..($docLblStart-1)
        $logoEnd = $lastColIndex >= 24 ? 4 : ($lastColIndex >= 14 ? 2 : 1);
        $docWidth = $lastColIndex >= 24 ? 8 : ($lastColIndex >= 14 ? 5 : 4);
        $docValWidth = (int) floor($docWidth / 2);
        $docLblWidth = $docWidth - $docValWidth;

        $docValStart = $lastColIndex - $docValWidth + 1;
        $docLblStart = $docValStart - $docLblWidth;
        $titleStart = $logoEnd + 1;
        $titleEnd = $docLblStart - 1;

        // Pastikan area judul minimal 2 kolom
        if ($titleEnd <= $titleStart) {
            $logoEnd = 1;
            $docLblStart = max(4, $lastColIndex - 2);
            $docValStart = $lastColIndex - 1;
            $titleStart = 2;
            $titleEnd = $docLblStart - 1;
        }

        // Bersihkan merge lama pada area kop
        self::unmergeOverlapping($sheet, $r1, $r5, 1, $lastColIndex);

        for ($r = $r1; $r <= $r5; $r++) {
            $sheet->getRowDimension($r)->setRowHeight(17.5);
        }

        // 1. Logo Box
        $logoEndCol = Coordinate::stringFromColumnIndex($logoEnd);
        if ($logoEnd > 1) {
            $sheet->mergeCells("A{$r1}:{$logoEndCol}{$r5}");
        } else {
            $sheet->mergeCells("A{$r1}:A{$r5}");
        }
        $sheet->getStyle("A{$r1}:{$logoEndCol}{$r5}")->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_WHITE]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        $logoPath = $opts['logo_path'] ?? public_path('images/logo-mms.png');
        if (is_file($logoPath)) {
            try {
                $drawing = new Drawing();
                $drawing->setPath($logoPath);
                $drawing->setCoordinates("A{$r1}");
                $drawing->setHeight(62);
                $drawing->setOffsetX(8);
                $drawing->setOffsetY(10);
                $drawing->setWorksheet($sheet);
            } catch (\Throwable $e) {
                $sheet->setCellValue("A{$r1}", 'PT. FJI');
            }
        } else {
            $sheet->setCellValue("A{$r1}", 'TPM');
        }

        // 2. Judul & Subjudul Tengah
        $tStartCol = Coordinate::stringFromColumnIndex($titleStart);
        $tEndCol = Coordinate::stringFromColumnIndex($titleEnd);
        $subjudul = trim((string) ($opts['subjudul'] ?? ''));
        $judul = trim((string) ($opts['judul'] ?? 'DOKUMEN STANDARISASI'));

        if ($subjudul !== '') {
            $rTitleEnd = $r1 + 2;
            $rSubStart = $r1 + 3;
            $sheet->mergeCells("{$tStartCol}{$r1}:{$tEndCol}{$rTitleEnd}");
            $sheet->setCellValueExplicit("{$tStartCol}{$r1}", $judul, DataType::TYPE_STRING);
            $sheet->getStyle("{$tStartCol}{$r1}:{$tEndCol}{$rTitleEnd}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 14, 'bold' => true, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_WHITE]],
            ]);

            $sheet->mergeCells("{$tStartCol}{$rSubStart}:{$tEndCol}{$r5}");
            $sheet->setCellValueExplicit("{$tStartCol}{$rSubStart}", $subjudul, DataType::TYPE_STRING);
            $sheet->getStyle("{$tStartCol}{$rSubStart}:{$tEndCol}{$r5}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 10, 'bold' => true, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_WHITE]],
            ]);
        } else {
            $sheet->mergeCells("{$tStartCol}{$r1}:{$tEndCol}{$r5}");
            $sheet->setCellValueExplicit("{$tStartCol}{$r1}", $judul, DataType::TYPE_STRING);
            $sheet->getStyle("{$tStartCol}{$r1}:{$tEndCol}{$r5}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 14, 'bold' => true, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_WHITE]],
            ]);
        }

        // 3. Kotak Kontrol Dokumen (5 baris)
        $dlStartCol = Coordinate::stringFromColumnIndex($docLblStart);
        $dlEndCol = Coordinate::stringFromColumnIndex($docValStart - 1);
        $dvStartCol = Coordinate::stringFromColumnIndex($docValStart);
        $dvEndCol = Coordinate::stringFromColumnIndex($lastColIndex);

        $docRows = [
            ['No. Dokumen', (string) ($opts['no_dokumen'] ?? '-')],
            ['Tgl. Terbit', (string) ($opts['tgl_terbit'] ?? date('d-M-y'))],
            ['Tgl. Revisi', (string) ($opts['tgl_revisi'] ?? '-')],
            ['Revisi', (string) ($opts['revisi'] ?? '-')],
            ['Halaman', (string) ($opts['halaman'] ?? '1/1')],
        ];

        foreach ($docRows as $idx => [$lbl, $val]) {
            $r = $r1 + $idx;
            if ($docValStart - 1 > $docLblStart) {
                $sheet->mergeCells("{$dlStartCol}{$r}:{$dlEndCol}{$r}");
            }
            if ($lastColIndex > $docValStart) {
                $sheet->mergeCells("{$dvStartCol}{$r}:{$dvEndCol}{$r}");
            }

            $sheet->setCellValueExplicit("{$dlStartCol}{$r}", $lbl, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("{$dvStartCol}{$r}", $val, DataType::TYPE_STRING);

            $sheet->getStyle("{$dlStartCol}{$r}:{$dlEndCol}{$r}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 9, 'bold' => true, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_HEADER]],
            ]);

            $sheet->getStyle("{$dvStartCol}{$r}:{$dvEndCol}{$r}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 9, 'bold' => false, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_WHITE]],
            ]);
        }

        // 4. Border kop dokumen
        $lastCol = Coordinate::stringFromColumnIndex($lastColIndex);
        self::applyBoxBorder($sheet, $r1, $r5, 1, $lastColIndex, Border::BORDER_MEDIUM, Border::BORDER_THIN);

        // Pemisah vertikal tegas antara logo, judul, dan kotak kontrol
        $sheet->getStyle("{$logoEndCol}{$r1}:{$logoEndCol}{$r5}")->getBorders()->getRight()->setBorderStyle(Border::BORDER_MEDIUM);
        $sheet->getStyle("{$tEndCol}{$r1}:{$tEndCol}{$r5}")->getBorders()->getRight()->setBorderStyle(Border::BORDER_MEDIUM);

        $next = $r5 + 1;
        if ($addSpacer) {
            $sheet->getRowDimension($next)->setRowHeight(8);
            $next++;
        }

        return $next;
    }

    /**
     * Gambar footer formal: Tabel Riwayat Revisi (kiri) + Blok Pengesahan (kanan: Approved Manager, Checked Supervisor, Issued Foreman).
     * Mengembalikan nomor baris terakhir yang digunakan.
     */
    public static function applyFooter(
        Worksheet $sheet,
        int $startRow,
        int $lastColIndex,
        array $opts = []
    ): int {
        $lastColIndex = max(6, $lastColIndex);

        // Baris spasi sebelum footer
        $sheet->getRowDimension($startRow)->setRowHeight(10);
        $r0 = $startRow + 1;
        $r1 = $r0 + 1;
        $r2 = $r0 + 2;
        $r3 = $r0 + 3;

        $sheet->getRowDimension($r0)->setRowHeight(18);
        $sheet->getRowDimension($r1)->setRowHeight(18);
        $sheet->getRowDimension($r2)->setRowHeight(20);
        $sheet->getRowDimension($r3)->setRowHeight(20);

        $roles = [
            ['Approved', (string) ($opts['approved_name'] ?? 'Manager')],
            ['Checked', (string) ($opts['checked_name'] ?? 'Supervisor')],
            ['Issued', (string) ($opts['issued_name'] ?? 'Foreman')],
        ];

        // Tentukan ukuran blok approval (3 kolom atau kelipatan 3 di kanan)
        $appPerRole = $lastColIndex >= 36 ? 6 : ($lastColIndex >= 18 ? 3 : ($lastColIndex >= 12 ? 2 : 1));
        $appTotalCols = $appPerRole * 3;
        $appStart = $lastColIndex - $appTotalCols + 1;

        // Gambar tabel revisi di kiri jika ruang mencukupi (minimal 6 kolom sebelum approval)
        $revEnd = $appStart - 2;
        if ($revEnd >= 6) {
            self::drawRevisionTable($sheet, $r0, 1, $revEnd);
        }

        // Gambar blok approval di kanan
        foreach ($roles as $idx => [$topLbl, $botLbl]) {
            $c1 = $appStart + $idx * $appPerRole;
            $c2 = $c1 + $appPerRole - 1;
            $s1 = Coordinate::stringFromColumnIndex($c1);
            $s2 = Coordinate::stringFromColumnIndex($c2);

            if ($c2 > $c1) {
                $sheet->mergeCells("{$s1}{$r0}:{$s2}{$r0}");
                $sheet->mergeCells("{$s1}{$r1}:{$s2}{$r2}");
                $sheet->mergeCells("{$s1}{$r3}:{$s2}{$r3}");
            } else {
                $sheet->mergeCells("{$s1}{$r1}:{$s1}{$r2}");
            }

            $sheet->setCellValueExplicit("{$s1}{$r0}", $topLbl, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("{$s1}{$r3}", $botLbl, DataType::TYPE_STRING);

            $sheet->getStyle("{$s1}{$r0}:{$s2}{$r0}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 9, 'bold' => true, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_HEADER]],
            ]);
            $sheet->getStyle("{$s1}{$r1}:{$s2}{$r2}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_WHITE]],
            ]);
            $sheet->getStyle("{$s1}{$r3}:{$s2}{$r3}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 9, 'bold' => true, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::FILL_HEADER]],
            ]);
        }

        self::applyBoxBorder($sheet, $r0, $r3, $appStart, $lastColIndex, Border::BORDER_MEDIUM, Border::BORDER_THIN);

        // Baris nama perusahaan di paling bawah
        $rCompany = $r3 + 2;
        $sheet->getRowDimension($r3 + 1)->setRowHeight(6);
        $sheet->getRowDimension($rCompany)->setRowHeight(20);
        $lastCol = Coordinate::stringFromColumnIndex($lastColIndex);
        $sheet->mergeCells("A{$rCompany}:{$lastCol}{$rCompany}");
        $sheet->setCellValueExplicit(
            "A{$rCompany}",
            (string) ($opts['company'] ?? 'PT. FUJI SEAT INDONESIA (SURYA CIPTA PLANT 2)'),
            DataType::TYPE_STRING
        );
        $sheet->getStyle("A{$rCompany}:{$lastCol}{$rCompany}")->applyFromArray([
            'font' => ['name' => self::FONT_NAME, 'size' => 10, 'bold' => true, 'color' => ['argb' => self::COLOR_BLACK]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);

        return $rCompany;
    }

    private static function drawRevisionTable(Worksheet $sheet, int $r0, int $cStart, int $cEnd): void
    {
        $r1 = $r0 + 1;
        $r2 = $r0 + 2;
        $r3 = $r0 + 3;
        $total = $cEnd - $cStart + 1;

        // Proporsi 6 bagian: Nomor(Hal|Rev) | Tanggal | Uraian Revisi | Tgl Implement | Tanggung Jawab | Sign
        $wNo = max(2, (int) round($total * 0.14));
        if ($wNo % 2 !== 0 && $total >= 8) {
            $wNo++;
        }
        $wHal = max(1, (int) floor($wNo / 2));
        $wRev = max(1, $wNo - $wHal);
        $wTgl = max(1, (int) round($total * 0.16));
        $wImpl = max(1, (int) round($total * 0.16));
        $wPic = max(1, (int) round($total * 0.12));
        $wSign = max(1, (int) round($total * 0.10));
        $wUraian = max(1, $total - ($wHal + $wRev + $wTgl + $wImpl + $wPic + $wSign));

        $cols = [
            ['hal', $cStart, $cStart + $wHal - 1],
            ['rev', $cStart + $wHal, $cStart + $wHal + $wRev - 1],
            ['tgl', $cStart + $wHal + $wRev, $cStart + $wHal + $wRev + $wTgl - 1],
            ['uraian', $cStart + $wHal + $wRev + $wTgl, $cStart + $wHal + $wRev + $wTgl + $wUraian - 1],
            ['impl', $cStart + $wHal + $wRev + $wTgl + $wUraian, $cStart + $wHal + $wRev + $wTgl + $wUraian + $wImpl - 1],
            ['pic', $cStart + $wHal + $wRev + $wTgl + $wUraian + $wImpl, $cStart + $wHal + $wRev + $wTgl + $wUraian + $wImpl + $wPic - 1],
            ['sign', $cStart + $wHal + $wRev + $wTgl + $wUraian + $wImpl + $wPic, $cEnd],
        ];

        $merge = function (int $ra, int $rb, int $ca, int $cb, string $text = '', bool $isHdr = false) use ($sheet) {
            $sa = Coordinate::stringFromColumnIndex($ca);
            $sb = Coordinate::stringFromColumnIndex($cb);
            if ($ra !== $rb || $ca !== $cb) {
                $sheet->mergeCells("{$sa}{$ra}:{$sb}{$rb}");
            }
            if ($text !== '') {
                $sheet->setCellValueExplicit("{$sa}{$ra}", $text, DataType::TYPE_STRING);
            }
            $sheet->getStyle("{$sa}{$ra}:{$sb}{$rb}")->applyFromArray([
                'font' => ['name' => self::FONT_NAME, 'size' => 8, 'bold' => $isHdr, 'color' => ['argb' => self::COLOR_BLACK]],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $isHdr ? self::FILL_HEADER : self::FILL_WHITE]],
            ]);
        };

        // Header
        $merge($r0, $r0, $cols[0][1], $cols[1][2], 'Nomor', true);
        $merge($r1, $r1, $cols[0][1], $cols[0][2], 'Hal', true);
        $merge($r1, $r1, $cols[1][1], $cols[1][2], 'Rev', true);
        $merge($r0, $r1, $cols[2][1], $cols[2][2], 'Tanggal', true);
        $merge($r0, $r1, $cols[3][1], $cols[3][2], 'Uraian Revisi', true);
        $merge($r0, $r1, $cols[4][1], $cols[4][2], 'Tanggal Implement', true);
        $merge($r0, $r1, $cols[5][1], $cols[5][2], 'Tanggung Jawab', true);
        $merge($r0, $r1, $cols[6][1], $cols[6][2], 'Sign', true);

        // 2 baris kosong riwayat revisi
        foreach ([$r2, $r3] as $rr) {
            foreach ($cols as [, $ca, $cb]) {
                $merge($rr, $rr, $ca, $cb, '', false);
            }
        }

        self::applyBoxBorder($sheet, $r0, $r3, $cStart, $cEnd, Border::BORDER_MEDIUM, Border::BORDER_THIN);
    }

    public static function applyBoxBorder(
        Worksheet $sheet,
        int $minR,
        int $maxR,
        int $minC,
        int $maxC,
        string $outer = Border::BORDER_MEDIUM,
        string $inner = Border::BORDER_THIN
    ): void {
        $start = Coordinate::stringFromColumnIndex($minC) . $minR;
        $end = Coordinate::stringFromColumnIndex($maxC) . $maxR;

        $sheet->getStyle("{$start}:{$end}")->getBorders()->getAllBorders()
            ->setBorderStyle($inner)->getColor()->setARGB(self::COLOR_BLACK);
        $sheet->getStyle("{$start}:{$end}")->getBorders()->getOutline()
            ->setBorderStyle($outer)->getColor()->setARGB(self::COLOR_BLACK);
    }

    public static function applyPrintSetup(
        Worksheet $sheet,
        int $lastRow,
        int $lastColIndex,
        bool $landscape = true,
        int $fitToHeight = 0
    ): void {
        $lastCol = Coordinate::stringFromColumnIndex($lastColIndex);
        $ps = $sheet->getPageSetup();
        $ps->setOrientation($landscape ? PageSetup::ORIENTATION_LANDSCAPE : PageSetup::ORIENTATION_PORTRAIT);
        $ps->setPaperSize(PageSetup::PAPERSIZE_A4);
        $ps->setFitToPage(true);
        $ps->setFitToWidth(1);
        $ps->setFitToHeight($fitToHeight);
        $ps->setHorizontalCentered(true);
        $ps->setPrintArea("A1:{$lastCol}{$lastRow}");

        $m = $sheet->getPageMargins();
        $m->setTop(0.3)->setBottom(0.3)->setLeft(0.25)->setRight(0.25)->setHeader(0.1)->setFooter(0.1);
    }

    private static function unmergeOverlapping(Worksheet $sheet, int $minR, int $maxR, int $minC, int $maxC): void
    {
        foreach (array_keys($sheet->getMergeCells()) as $range) {
            $parts = Coordinate::splitRange($range)[0];
            $c1 = Coordinate::coordinateFromString($parts[0]);
            $c2 = Coordinate::coordinateFromString($parts[1] ?? $parts[0]);
            $col1 = Coordinate::columnIndexFromString($c1[0]);
            $row1 = (int) $c1[1];
            $col2 = Coordinate::columnIndexFromString($c2[0]);
            $row2 = (int) $c2[1];

            if (!($row2 < $minR || $row1 > $maxR || $col2 < $minC || $col1 > $maxC)) {
                $sheet->unmergeCells($range);
            }
        }
    }
}
