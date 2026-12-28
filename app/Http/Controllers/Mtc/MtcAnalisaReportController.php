<?php

namespace App\Http\Controllers\Mtc;

use App\Http\Controllers\Controller;
use App\Models\Rrf;
use App\Models\RrfAnalysis;
use App\Services\Excel\MtcExcelHelper;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;

class MtcAnalisaReportController extends Controller
{
    public function show(Request $request, Rrf $rrf)
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $a = RrfAnalysis::where('rrf_id', $rrf->id)->first();

        if (!$a) {
            return redirect('/mtc/laporan/analisa/' . $rrf->id)->with('error', 'Isi dan simpan analisa dulu.');
        }

        $rrf->load(['mtcRepair', 'photos']);
        $rep = $rrf->mtcRepair;

        $analisa = $a->toArray();
        foreach (RrfAnalysis::LAMPIRAN as $k) {
            $analisa[$k] = $a->lampiran($k);
        }

        return Inertia::render('Mtc/Laporan/Report', [
            'rrf' => [
                'id'              => $rrf->id,
                'rrf_no'          => $rrf->rrf_no,
                'tanggal'         => $this->tanggal($rrf),
                'customer'        => $rep?->division_pelapor,
                'problem'         => $rep?->problem,
                'counter_measure' => $rrf->counter_measure,
                'photos'          => $rrf->photos->map(fn ($p) => [
                    'tipe' => $p->tipe,
                    'url'  => '/storage/' . ltrim($p->file_path, '/'),
                ])->values(),
            ],
            'analisa' => $analisa,
        ]);
    }

    private function tanggal(Rrf $rrf): ?string
    {
        $raw = $rrf->mtcRepair?->getRawOriginal('req_start_at');

        return $raw ? Carbon::parse($raw, 'UTC')->setTimezone('Asia/Jakarta')->format('d-M-y') : null;
    }

    /** Excel dengan susunan yang sama seperti form FM-035. */
    public function export(Request $request, Rrf $rrf)
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $a = RrfAnalysis::where('rrf_id', $rrf->id)->first();

        if (!$a) {
            return back()->with('error', 'Isi dan simpan analisa dulu.');
        }

        $rrf->load(['mtcRepair', 'photos']);
        $rep = $rrf->mtcRepair;

        $wb = new Spreadsheet();
        $wb->getDefaultStyle()->getFont()->setName('Arial')->setSize(9);
        $ws = $wb->getActiveSheet();
        $ws->setTitle('Report');

        foreach ([16, 18, 12, 5, 22, 16, 16, 8, 8, 16, 16, 16] as $i => $w) {
            $ws->getColumnDimension(chr(65 + $i))->setWidth($w);
        }

        $isi = function (string $range, $nilai = null, bool $tebal = false) use ($ws) {
            if (str_contains($range, ':')) {
                $ws->mergeCells($range);
            }
            $ws->setCellValueExplicit(explode(':', $range)[0], (string) $nilai, 's');
            $st = $ws->getStyle($range);
            $st->getBorders()->getAllBorders()->setBorderStyle('thin');
            $st->getAlignment()->setWrapText(true)->setVertical('top');
            $st->getFont()->setBold($tebal);
        };

        $judul = function (string $range, string $warna = 'D9D9D9') use ($ws) {
            $st = $ws->getStyle($range);
            $st->getFill()->setFillType('solid')->getStartColor()->setARGB('FF' . $warna);
            $st->getFont()->setBold(true);
        };

        $gambar = function (?string $file, string $sel, int $lebar, int $tinggi, int $x = 6, int $y = 4) use ($ws) {
            $path = $file ? Storage::disk('public')->path($file) : null;
            if (!$path || !is_file($path)) {
                return;
            }
            $d = new Drawing();
            $d->setPath($path);
            $d->setWidthAndHeight($lebar, $tinggi);
            $d->setCoordinates($sel);
            $d->setOffsetX($x);
            $d->setOffsetY($y);
            $d->setWorksheet($ws);
        };

        // Kop
        $isi('A1:I1', "PROBLEM ANALYSIS DAN COUNTERMEASURE REPORT NG INTERNAL\nPT. FUJI SEAT INDONESIA", true);
        $ws->getStyle('A1')->getFont()->setSize(16);
        $ws->getStyle('A1')->getAlignment()->setHorizontal('center')->setVertical('center');
        $ws->getRowDimension(1)->setRowHeight(58);

        foreach (['J' => ['Approved', 'Manager'], 'K' => ['Checked', 'Supervisor'], 'L' => ['Issued', 'Foreman']] as $k => [$atas, $jabatan]) {
            $isi("{$k}1", $atas);
            $isi("{$k}2:{$k}3");
            $isi("{$k}4", $jabatan);
            $ws->getStyle("{$k}1:{$k}4")->getAlignment()->setHorizontal('center');
        }

        foreach ([
            2 => ['NO NG INTERNAL', $rrf->rrf_no, 'PROBLEM', $rep?->problem],
            3 => ['TANGGAL', $this->tanggal($rrf), 'PART NAME', $a->part_name],
            4 => ['CUSTOMER', $rep?->division_pelapor, 'PART NO', $a->part_no],
        ] as $r => [$l1, $v1, $l2, $v2]) {
            $isi("A{$r}", $l1, true);
            $isi("B{$r}", $v1);
            $isi("C{$r}:D{$r}", $l2, true);
            $isi("E{$r}:I{$r}", $v2, $r === 2);
            $ws->getRowDimension($r)->setRowHeight(22);
        }

        // 1 - 3
        foreach (['A6:B6' => '1. Analisa Masalah / Foto Problem', 'C6:H6' => '2. Potensi Penyebab Masalah', 'I6:L6' => '3. Why Why Analisa'] as $range => $t) {
            $isi($range, $t);
            $judul($range);
        }
        foreach (['C7' => '4M', 'D7' => 'NO', 'E7' => 'POTENSI PENYEBAB', 'F7' => 'Standart', 'G7' => 'Actual', 'H7' => 'Judge', 'I7' => '', 'J7:L7' => 'TERBUAT'] as $sel => $t) {
            $isi($sel, $t);
        }
        $judul('C7:L7', 'F2F2F2');

        $cek = collect($a->cek_4m ?? []);
        $r   = 8;
        $no  = 0;
        foreach (['man' => 'MAN', 'machine' => 'MACHINE', 'method' => 'METHODE', 'material' => 'MATERIAL', 'environment' => 'ENVIRONMENT', '' => '-'] as $kode => $label) {
            $baris = $cek->filter(fn ($c) => ($c['kategori'] ?? '') == $kode)->values();
            if (in_array($kode, ['environment', ''], true) && $baris->isEmpty()) {
                continue;
            }
            $n = max(3, $baris->count());
            $isi("C{$r}:C" . ($r + $n - 1), $label, true);
            for ($i = 0; $i < $n; $i++, $r++) {
                $c     = $baris->get($i);
                $hasil = $c['hasil'] ?? null;
                $isi("D{$r}", $c ? ++$no : null);
                $isi("E{$r}", $c['potensi'] ?? null);
                $isi("F{$r}", $c['std'] ?? null);
                $isi("G{$r}", $c['act'] ?? null);
                $isi("H{$r}", $hasil === 'X' ? 'NG' : ($hasil === 'O' ? 'OK' : null));
                $ws->getRowDimension($r)->setRowHeight(24);
                if ($hasil === 'X') {
                    $judul("D{$r}:H{$r}", 'FFFF00');
                }
            }
        }
        $akhir = $r - 1;

        // Kotak 1: teks problem di atas, foto before di bawahnya
        $isi("A8:B{$akhir}", $rep?->problem, true);
        foreach ($rrf->photos->where('tipe', 'before')->values() as $i => $f) {
            $gambar($f->file_path, 'A8', 115, 100, 6 + ($i % 2) * 121, 30 + intdiv($i, 2) * 108);
        }

        $w = 0;
        foreach (['Why 1' => $a->why_1, 'Why 2' => $a->why_2, 'Why 3' => $a->why_3, 'Why 4' => $a->why_4, 'Why 5' => $a->why_5, 'Akar' => $a->root_cause] as $label => $teks) {
            $s = 8 + $w++ * 2;
            $e = $label === 'Akar' ? $akhir : $s + 1;
            $isi("I{$s}:I{$e}", $label, true);
            $isi("J{$s}:L{$e}", $teks);
        }

        // 4 - 5: empat kolom, teks di atas, lalu gambar (6 baris) + penjelasan (1 baris)
        $s4 = $akhir + 2;
        $isi("A{$s4}:J{$s4}", '4. Countermeasure');
        $isi("K{$s4}:L{$s4}", '5. Potensi Berulang');
        $judul("A{$s4}:L{$s4}");
        $sub = $s4 + 1;
        $b   = $s4 + 2;

        $standar = $cek->where('hasil', 'X')->filter(fn ($c) => filled($c['std'] ?? null))
            ->map(fn ($c) => 'Standar ' . ($c['potensi'] ?? '') . ': ' . $c['std'])->implode("\n");

        $after = $rrf->photos->where('tipe', 'after')->values()
            ->map(fn ($p) => ['path' => $p->file_path, 'ket' => null])->all();

        $kolom = [
            ['A', 'C', '4.1 Temporary Action', $rrf->counter_measure, $after],
            ['D', 'G', '4.2 Corrective Action', $a->corrective_text, $a->corrective ?? []],
            ['H', 'J', '4.3 Preventive Action', $a->preventive_text, $a->preventive_foto ?? []],
            ['K', 'L', 'Occurrence', trim($a->berulang_text . "\n" . $standar), $a->berulang_foto ?? []],
        ];
        $maks = max(array_map(fn ($k) => count($k[4]), $kolom));
        $e    = $b + 3 + max(8, (int) ceil($maks / 2) * 7);

        $belah = [
            'A' => [['A', 'A'], ['B', 'C']],
            'D' => [['D', 'E'], ['F', 'G']],
            'H' => [['H', 'I'], ['J', 'J']],
            'K' => [['K', 'K'], ['L', 'L']],
        ];

        $lebarKolom = fn (string $a, string $z) => array_sum(array_map(
            fn ($c) => $ws->getColumnDimension($c)->getWidth(), range($a, $z)
        ));

        // tiap kotak foto minimal selebar 26 karakter
        foreach ($kolom as [$d, , , , $foto]) {
            foreach (count($foto) ? $belah[$d] : [] as [$awal, $ujung]) {
                $kurang = 26 - $lebarKolom($awal, $ujung);
                if ($kurang > 0) {
                    $dim = $ws->getColumnDimension($ujung);
                    $dim->setWidth($dim->getWidth() + $kurang);
                }
            }
        }

        // foto ditaruh di kanvas putih seukuran kotak, lalu dikunci ke sel
        $pasang = function (string $file, string $awal, string $ujung, int $r) use ($ws, $lebarKolom) {
            $path = Storage::disk('public')->path($file);
            if (!is_file($path) || !($src = @imagecreatefromstring(file_get_contents($path)))) {
                return;
            }

            // foto HP sering tersimpan miring
            $exif  = function_exists('exif_read_data') ? @exif_read_data($path) : false;
            $sudut = [3 => 180, 6 => -90, 8 => 90][$exif['Orientation'] ?? 1] ?? 0;
            if ($sudut) {
                $src = imagerotate($src, $sudut, 0);
            }

            $W = (int) ($lebarKolom($awal, $ujung) * 14); // 2x ukuran tampil agar tajam
            $H = 6 * 28 * 2;                              // 6 baris x 28 px
            $kanvas = imagecreatetruecolor($W, $H);
            imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));

            $skala = min(($W - 24) / imagesx($src), ($H - 24) / imagesy($src));
            $lb = (int) (imagesx($src) * $skala);
            $tg = (int) (imagesy($src) * $skala);
            imagecopyresampled($kanvas, $src, intdiv($W - $lb, 2), intdiv($H - $tg, 2), 0, 0, $lb, $tg, imagesx($src), imagesy($src));

            $d = new \PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing();
            $d->setImageResource($kanvas);
            $d->setRenderingFunction(\PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing::RENDERING_JPEG);
            $d->setMimeType(\PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing::MIMETYPE_JPEG);
            $d->setResizeProportional(false);
            $d->setCoordinates("{$awal}{$r}");
            $d->setCoordinates2(chr(ord($ujung) + 1) . ($r + 6));
            $d->setOffsetX(1);
            $d->setOffsetY(1);
            $d->setOffsetX2(0);
            $d->setOffsetY2(0);
            $d->setWorksheet($ws);
        };

        $barisKet = [];

        foreach ($kolom as [$d, $s, $kepala, $teks, $foto]) {
            $isi("{$d}{$sub}:{$s}{$sub}", $kepala);
            $judul("{$d}{$sub}:{$s}{$sub}", 'F2F2F2');
            $isi("{$d}{$b}:{$s}" . ($b + 3), $teks);

            foreach (array_values($foto) as $i => $f) {
                [$awal, $ujung] = $belah[$d][$i % 2];
                $r   = $b + 4 + intdiv($i, 2) * 7;
                $ket = $r + 6;

                $ws->mergeCells("{$awal}{$r}:{$ujung}" . ($r + 5));
                $pasang($f['path'], $awal, $ujung, $r);

                if ($awal !== $ujung) {
                    $ws->mergeCells("{$awal}{$ket}:{$ujung}{$ket}");
                }
                $ws->setCellValueExplicit("{$awal}{$ket}", (string) ($f['ket'] ?? ''), 's');
                $ws->getStyle("{$awal}{$ket}")->getAlignment()->setWrapText(true)->setVertical('top')->setHorizontal('center');
                $barisKet[$ket] = true;
            }

            $ws->getStyle("{$d}{$sub}:{$s}{$e}")->getBorders()->getOutline()->setBorderStyle('thin');
        }

        for ($i = $b; $i <= $e; $i++) {
            $ws->getRowDimension($i)->setRowHeight(isset($barisKet[$i]) ? 32 : 21);
        }

        $last = $e + 1;
        $isi("A{$last}:L{$last}", 'PT. FUJI SEAT INDONESIA', true);
        $ws->getStyle("A{$last}")->getAlignment()->setHorizontal('center');

        foreach (['A1:L4', "A6:B{$akhir}", "C6:H{$akhir}", "I6:L{$akhir}", "A{$s4}:J{$e}", "K{$s4}:L{$e}", "A1:L{$last}"] as $kotak) {
            $ws->getStyle($kotak)->getBorders()->getOutline()->setBorderStyle('medium');
        }

        $ws->setShowGridlines(false);
        $ws->getPageMargins()->setTop(0.3)->setBottom(0.3)->setLeft(0.25)->setRight(0.25);
        $ws->getPageSetup()->setHorizontalCentered(true)->setOrientation('landscape')->setPaperSize(9)
            ->setFitToWidth(1)->setFitToHeight(1)->setPrintArea("A1:L{$last}");

        $nama = 'Report-' . str_replace(['/', '\\'], '-', (string) ($rrf->rrf_no ?? $rrf->id)) . '.xlsx';

        return MtcExcelHelper::unduh($wb, $nama);
    }
}
