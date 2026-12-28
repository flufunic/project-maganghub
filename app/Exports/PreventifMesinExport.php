<?php

namespace App\Exports;

use App\Services\Excel\FormalExcelTemplate;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class PreventifMesinExport implements FromArray, WithColumnWidths, WithEvents
{
    protected array $data;
    protected int $jumlahHari;
    protected array $total;

    public function __construct(
        array $data,
        int $jumlahHari,
        array $total
    ) {
        $this->data = $data;
        $this->jumlahHari = $jumlahHari;
        $this->total = $total;
    }

    public function array(): array
    {
        $data = $this->data;

        // Tambahkan baris TOTAL DOT dan HOT di paling bawah
        $totalRow = array_fill(0, 9 + $this->jumlahHari, '');

        $totalRow[0] = 'TOTAL';
        $totalRow[6] = $this->total['dot'] ?? '';
        $totalRow[7] = $this->total['hot'] ?? '';

        $data[] = $totalRow;

        return $data;
    }

    public function columnWidths(): array
    {
        $widths = [
            'A' => 15, // Divisi
            'B' => 8,  // No
            'C' => 40, // Item Preventif
            'D' => 15, // Periode
            'E' => 12, // Durasi
            'F' => 15, // Total Durasi
            'G' => 10, // DOT
            'H' => 10, // HOT
            'I' => 10, // Status
        ];

        $firstDateColumn = 10;

        for ($i = 0; $i < $this->jumlahHari; $i++) {
            $column = $this->getExcelColumn(
                $firstDateColumn + $i
            );

            $widths[$column] = 5;
        }

        return $widths;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setShowGridlines(false);

                $highestRow = $sheet->getHighestRow();
                $highestColumn = $sheet->getHighestColumn();
                $lastColIndex = Coordinate::columnIndexFromString($highestColumn);

                $judul = trim((string) ($sheet->getCell('A1')->getValue() ?: 'LIST PREVENTIF MESIN'));
                $sheet->setCellValue('A1', '');

                // Cari baris header tabel ('Divisi' di kolom A)
                $headerRow = 2;
                for ($r = 1; $r <= min(10, $highestRow); $r++) {
                    if (trim((string) $sheet->getCell("A{$r}")->getValue()) === 'Divisi') {
                        $headerRow = $r;
                        break;
                    }
                }

                // Geser agar header tabel berada di baris 7 (setelah kop 1..5 + spasi 6)
                if ($headerRow < 7) {
                    $shift = 7 - $headerRow;
                    $sheet->insertNewRowBefore($headerRow, $shift);
                    $headerRow = 7;
                    $highestRow += $shift;
                }

                FormalExcelTemplate::applyHeader($sheet, $lastColIndex, [
                    'judul' => $judul,
                    'no_dokumen' => 'FJI-MTC-PRV-001',
                    'tgl_terbit' => date('d-M-y'),
                    'tgl_revisi' => '-',
                    'revisi' => '-',
                    'halaman' => '1/1',
                ], 1, true);

                $dataStart = $headerRow + 1;

                // Header tabel
                $sheet->getStyle("A{$headerRow}:{$highestColumn}{$headerRow}")->applyFromArray([
                    'font' => ['name' => 'Calibri', 'size' => 10, 'bold' => true],
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_CENTER,
                        'vertical' => Alignment::VERTICAL_CENTER,
                        'wrapText' => true,
                    ],
                ]);
                $sheet->getRowDimension($headerRow)->setRowHeight(28);

                // Alignment & tinggi baris data
                if ($highestRow >= $dataStart) {
                    $sheet->getStyle("A{$dataStart}:{$highestColumn}{$highestRow}")->applyFromArray([
                        'font' => ['name' => 'Calibri', 'size' => 9],
                        'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
                    ]);
                    $sheet->getStyle("A{$dataStart}:B{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("D{$dataStart}:{$highestColumn}{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
                    $sheet->getStyle("C{$dataStart}:C{$highestRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setWrapText(true);
                }

                // Merge Divisi yang sama (kecuali baris TOTAL)
                $dataEnd = $highestRow;
                if (strtoupper(trim((string) $sheet->getCell("A{$highestRow}")->getValue())) === 'TOTAL') {
                    $sheet->getStyle("A{$highestRow}:{$highestColumn}{$highestRow}")->applyFromArray([
                        'font' => ['name' => 'Calibri', 'size' => 10, 'bold' => true],
                        'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F2F2F2']],
                    ]);
                    $dataEnd = $highestRow - 1;
                }

                $startRow = $dataStart;
                while ($startRow <= $dataEnd) {
                    $divisi = $sheet->getCell("A{$startRow}")->getValue();
                    if ($divisi === null || $divisi === '') {
                        $startRow++;
                        continue;
                    }
                    $endRow = $startRow + 1;
                    while ($endRow <= $dataEnd) {
                        $nextDivisi = $sheet->getCell("A{$endRow}")->getValue();
                        if ($nextDivisi !== null && $nextDivisi !== '' && $nextDivisi !== $divisi) {
                            break;
                        }
                        $endRow++;
                    }
                    $mergeEnd = $endRow - 1;
                    if ($mergeEnd > $startRow) {
                        $sheet->mergeCells("A{$startRow}:A{$mergeEnd}");
                        $sheet->getStyle("A{$startRow}:A{$mergeEnd}")->getAlignment()
                            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                            ->setVertical(Alignment::VERTICAL_CENTER);
                    }
                    $startRow = $endRow;
                }

                // Merge kolom informasi PLAN + ACT
                $columnsToMerge = ['B', 'C', 'D', 'E', 'F', 'G', 'H'];
                $rowPtr = $dataStart;
                while ($rowPtr + 1 <= $dataEnd) {
                    $actRow = $rowPtr + 1;
                    foreach ($columnsToMerge as $column) {
                        $sheet->mergeCells("{$column}{$rowPtr}:{$column}{$actRow}");
                        $sheet->getStyle("{$column}{$rowPtr}:{$column}{$actRow}")
                            ->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
                    }
                    $rowPtr += 2;
                }

                FormalExcelTemplate::applyBoxBorder($sheet, $headerRow, $highestRow, 1, $lastColIndex, Border::BORDER_MEDIUM, Border::BORDER_THIN);

                $footerEnd = FormalExcelTemplate::applyFooter($sheet, $highestRow + 1, $lastColIndex, [
                    'approved_name' => 'Manager',
                    'checked_name' => 'Supervisor',
                    'issued_name' => 'Foreman',
                ]);

                FormalExcelTemplate::applyPrintSetup($sheet, $footerEnd, $lastColIndex, true, 0);
            },
        ];
    }

    private function getExcelColumn(int $number): string
    {
        $column = '';

        while ($number > 0) {

            $remainder = ($number - 1) % 26;

            $column =
                chr(65 + $remainder)
                . $column;

            $number = intdiv(
                $number - 1,
                26
            );
        }

        return $column;
    }
}