<?php

namespace App\Services\Excel;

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
 * Helper bersama untuk export Excel agar tata letak, gaya, grafik, dan foto
 * persis mengikuti template di folder Google Drive "downtime".
 */
class MtcExcelHelper
{
    public const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    public const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    public const WARNA = ['2563EB', '10B981', '8B5CF6', 'EF4444', '06B6D4', 'EC4899', '84CC16', '6366F1', '14B8A6', 'A855F7'];
    public const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public static function sel(int $kolom, int $baris): string
    {
        return '$' . Coordinate::stringFromColumnIndex($kolom) . '$' . $baris;
    }

    public static function rentang(int $k1, int $b1, int $k2, int $b2): string
    {
        return self::sel($k1, $b1) . ':' . self::sel($k2, $b2);
    }

    public static function ref(Worksheet $ws, string $rentang): string
    {
        return "'" . str_replace("'", "''", $ws->getTitle()) . "'!" . $rentang;
    }

    public static function aman($nilai)
    {
        return is_string($nilai) && str_starts_with($nilai, '=') ? ' ' . $nilai : $nilai;
    }

    public static function borderTipis(Worksheet $ws, string $range): void
    {
        $ws->getStyle($range)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
    }

    public static function borderKotak(Worksheet $ws, string $range): void
    {
        $ws->getStyle($range)->getBorders()->getOutline()->setBorderStyle(Border::BORDER_MEDIUM);
    }

    public static function headerStyle(Worksheet $ws, string $range, string $bg = 'FF0B1A4D', string $fg = 'FFFFFFFF'): void
    {
        $ws->getStyle($range)->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['argb' => $fg]],
            'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $bg]],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER, 'wrapText' => true],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN]],
        ]);
    }

    public static function foto(Worksheet $ws, ?string $path, string $sel, int $offsetX = 4, int $tinggi = 90): void
    {
        if (!$path || !is_file($path)) {
            return;
        }

        try {
            $d = new Drawing();
            $d->setPath($path);
            $d->setHeight($tinggi);
            $d->setCoordinates($sel);
            $d->setOffsetX($offsetX);
            $d->setOffsetY(4);
            $d->setWorksheet($ws);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function grafik(
        Worksheet $ws,
        string $id,
        string $judul,
        string $kategori,
        int $jumlah,
        array $batang,
        array $garis,
        string $kiri,
        string $kanan,
        bool $tumpuk = false,
        bool $numerik = false
    ): void {
        if (!$batang && !$garis) {
            return;
        }

        $tipeKat = $numerik ? DataSeriesValues::DATASERIES_TYPE_NUMBER : DataSeriesValues::DATASERIES_TYPE_STRING;

        $susun = function (array $daftar, bool $garisan) use ($ws, $kategori, $jumlah, $tipeKat) {
            $label = [];
            $kat   = [];
            $nilai = [];

            foreach ($daftar as [$sel, $rentang, $warna]) {
                $label[] = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING, self::ref($ws, $sel), null, 1);
                $kat[]   = new DataSeriesValues($tipeKat, self::ref($ws, $kategori), null, $jumlah);

                $v = new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER, self::ref($ws, $rentang), null, $jumlah);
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

    public static function unduh(Spreadsheet $wb, string $nama)
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lap');

        try {
            $writer = new Xlsx($wb);
            $writer->setIncludeCharts(true);
            $writer->save($tmp);
        } catch (\Throwable $e) {
            report($e);
            $writer = new Xlsx($wb);
            $writer->setIncludeCharts(false);
            $writer->save($tmp);
        }

        return response()->download($tmp, $nama, ['Content-Type' => self::XLSX])->deleteFileAfterSend(true);
    }
}
