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

        $rrf->load(['mtcRepair', 'photos', 'approvals.user:id,name']);

        $repair = $rrf->mtcRepair;
        $raw    = $repair?->getRawOriginal('req_start_at');
        $mulai  = $raw ? Carbon::parse($raw, 'UTC')->setTimezone('Asia/Jakarta') : null;

        return Inertia::render('Mtc/Laporan/Report', [
            'rrf' => [
                'id'              => $rrf->id,
                'rrf_no'          => $rrf->rrf_no,
                'tanggal'         => $mulai?->format('d-M-y'),
                'line'            => $repair?->location,
                'problem'         => $repair?->problem,
                'mesin'           => $repair?->machine,
                'mesin_no'        => $repair?->machine_no,
                'counter_measure' => $rrf->counter_measure,
                'foreman'         => $rrf->pic_nama,
                'supervisor'      => $rrf->approvals->where('status', 'disetujui')->sortBy('id')->last()?->user?->name,
                'photos'          => $rrf->photos->map(fn ($p) => [
                    'tipe' => $p->tipe,
                    'url'  => '/storage/' . ltrim($p->file_path, '/'),
                ])->values(),
            ],
            'analisa' => array_merge($a->toArray(), [
                'target_selesai' => $a->target_selesai?->format('d/m/Y'),
            ]),
        ]);
    }

    /** Excel dengan susunan yang sama seperti report web. */
    public function export(Request $request, Rrf $rrf)
    {
        abort_unless(in_array($request->user()?->role, ['admin', 'pimpinan'], true), 403);
        abort_unless($rrf->status === 'terverifikasi', 404);

        $a = RrfAnalysis::where('rrf_id', $rrf->id)->first();

        if (!$a) {
            return back()->with('error', 'Isi dan simpan analisa dulu.');
        }

        $rrf->load(['mtcRepair', 'photos']);
        $rep   = $rrf->mtcRepair;
        $raw   = $rep?->getRawOriginal('req_start_at');
        $tgl   = $raw ? Carbon::parse($raw, 'UTC')->setTimezone('Asia/Jakarta')->format('d-M-y') : null;

        $wb = new Spreadsheet();
        $ws = $wb->getActiveSheet();
        $ws->setTitle('Report');
        $wb->getDefaultStyle()->getFont()->setSize(9);

        foreach ([16, 18, 12, 5, 22, 16, 16, 8, 8, 16, 16, 16] as $i => $w) {
            $ws->getColumnDimension(chr(65 + $i))->setWidth($w);
        }

        // Tulis nilai (selalu sebagai teks), merge, beri garis
        $isi = function (string $range, $nilai = null, bool $tebal = false) use ($ws) {
            $awal = explode(':', $range)[0];
            if (str_contains($range, ':')) {
                $ws->mergeCells($range);
            }
            $ws->setCellValueExplicit($awal, (string) $nilai, 's');
            $st = $ws->getStyle($range);
            $st->getBorders()->getAllBorders()->setBorderStyle('thin');
            $st->getAlignment()->setWrapText(true)->setVertical('top');
            $st->getFont()->setBold($tebal);
        };

        // Kop
        $isi('A1:I1', "PROBLEM ANALYSIS DAN COUNTERMEASURE REPORT\nPT. FUJI SEAT INDONESIA", true);
        $ws->getStyle('A1')->getFont()->setSize(20);
        $ws->getStyle('A1')->getAlignment()->setHorizontal('center')->setVertical('center');
        $ws->getRowDimension(1)->setRowHeight(58);
        foreach (['J' => ['Approved', null, 'Manager'], 'K' => ['Checked', null, 'Supervisor'], 'L' => ['Issued', null, 'Foreman']] as $k => [$atas, $nama, $jabatan]) {
            $isi("{$k}1", $atas);
            $isi("{$k}2:{$k}3", $nama);
            $isi("{$k}4", $jabatan);
            $ws->getStyle("{$k}1:{$k}4")->getAlignment()->setHorizontal('center')->setVertical('bottom');
        }
        foreach ([
            2 => ['NO RRF', $rrf->rrf_no, 'PROBLEM', $rep?->problem],
            3 => ['TANGGAL', $tgl, 'MESIN', $rep?->machine],
            4 => ['LINE', $rep?->location, 'NO MESIN', $rep?->machine_no],
        ] as $r => [$l1, $v1, $l2, $v2]) {
            $isi("A{$r}", $l1);
            $isi("B{$r}", $v1);
            $isi("C{$r}:D{$r}", $l2);
            $isi("E{$r}:I{$r}", $v2, $r === 2);
            $ws->getRowDimension($r)->setRowHeight(22);
        }

        // 1 - 3
        $isi('A6:B6', '1. Analisa Masalah / Foto Problem', true);
        $isi('C6:H6', '2. Potensi Penyebab Masalah', true);
        $isi('I6:L6', '3. Why Why Analisa', true);
        foreach (['C' => '4M', 'D' => 'NO', 'E' => 'POTENSI PENYEBAB', 'F' => 'Standart', 'G' => 'Actual', 'H' => 'Judge'] as $k => $h) {
            $isi("{$k}7", $h, true);
        }
        $isi('I7');
        $isi('J7:L7', 'TERBUAT', true);

        $cek = collect($a->cek_4m ?? []);
        $r   = 8;
        $no  = 0;
        foreach (['man' => 'MAN', 'machine' => 'MACHINE', 'method' => 'METHODE', 'material' => 'MATERIAL', 'environment' => 'ENVIRONMENT', '' => '-'] as $kode => $label) {
            $baris = $cek->filter(fn ($c) => ($c['kategori'] ?? '') == $kode)->values();
            if (in_array($kode, ['environment', ''], true) && $baris->isEmpty()) {
                continue;
            }
            $tinggi = max(3, $baris->count());
            $isi("C{$r}:C" . ($r + $tinggi - 1), $label, true);
            for ($i = 0; $i < $tinggi; $i++, $r++) {
                $c     = $baris->get($i);
                $hasil = $c['hasil'] ?? null;
                $isi("D{$r}", $c ? ++$no : null);
                $isi("E{$r}", $c['potensi'] ?? null);
                $isi("F{$r}", $c['std'] ?? null);
                $isi("G{$r}", $c['act'] ?? null);
                $isi("H{$r}", $hasil === 'X' ? 'NG' : ($hasil === 'O' ? 'OK' : null));
                $ws->getRowDimension($r)->setRowHeight(24);
                if ($hasil === 'X') {
                    $ws->getStyle("D{$r}:H{$r}")->getFill()->setFillType('solid')->getStartColor()->setARGB('FFE7E6E6');
                }
            }
        }
        $akhir = $r - 1;
        $isi("A8:B{$akhir}");

        // 12 baris atau lebih, dibagi ke Why 1-5 dan Akar masalah
        $w = 0;
        foreach (['Why 1' => $a->why_1, 'Why 2' => $a->why_2, 'Why 3' => $a->why_3, 'Why 4' => $a->why_4, 'Why 5' => $a->why_5, 'Akar' => $a->root_cause] as $label => $teks) {
            $s = 8 + $w * 2;
            $e = $label === 'Akar' ? $akhir : $s + 1;
            $isi("I{$s}:I{$e}", $label, true);
            $isi("J{$s}:L{$e}", $teks, $label === 'Akar');
            $w++;
        }

        // 4 - 5
        $r = $akhir + 2;
        $isi("A{$r}:J{$r}", '4. Countermeasure', true);
        $isi("K{$r}:L{$r}", '5. Potensi Berulang', true);
        $r++;
        $isi("A{$r}:C{$r}", '4.1 Temporary Action', true);
        $isi("D{$r}:G{$r}", '4.2 Corrective Action', true);
        $isi("H{$r}:J{$r}", '4.3 Preventive Action', true);
        $isi("K{$r}:L{$r}", 'Occurrence', true);
        $b = $r + 1;
        // Kotak 4.2 memanjang sesuai jumlah foto after (2 foto per baris)
        $barisFoto = (int) ceil($rrf->photos->where('tipe', 'after')->count() / 2);
        $e = max($b + 11, $b + 3 + $barisFoto * 6);

        $preventif = collect(['What' => $a->cm_what, 'Why' => $a->cm_why, 'Where' => $a->cm_where, 'When' => $a->cm_when, 'Who' => $a->cm_who, 'How' => $a->cm_how, 'PIC follow up' => $a->pic_followup, 'Target' => $a->target_selesai?->format('d/m/Y')])
            ->filter()->map(fn ($v, $k) => "{$k}: {$v}")->implode("\n");
        $hasil = $a->hasil ? ($a->hasil === 'efektif' ? 'Efektif' : 'Belum efektif') : null;
        $standar = $cek->where('hasil', 'X')->map(fn ($c) => ($c['potensi'] ?? '') . ': ' . ($c['std'] ?? ''))->implode("\n");

        $isi("A{$b}:C{$e}", $a->temporary_action);
        $isi("D{$b}:G" . ($b + 3), $rrf->counter_measure);
        $isi('D' . ($b + 4) . ":G{$e}");
        $isi("H{$b}:J{$e}", $preventif);
        $isi("K{$b}:L" . ($b + 5), implode("\n", array_filter([ucfirst((string) $a->jenis_problem), $a->evaluasi, $hasil])));
        $isi('K' . ($b + 6) . ':L' . ($b + 6), 'STANDAR', true);
        $isi('K' . ($b + 7) . ":L{$e}", $standar);
        for ($i = $b; $i <= $e; $i++) {
            $ws->getRowDimension($i)->setRowHeight(20);
        }

        // Foto: before di kotak 1 (ke bawah), after di kotak 4.2 (ke samping)
        foreach (['before' => 'A8', 'after' => 'D' . ($b + 4)] as $tipe => $sel) {
            foreach ($rrf->photos->where('tipe', $tipe)->values() as $i => $foto) {
                $path = Storage::disk('public')->path($foto->file_path);
                if (!is_file($path)) {
                    continue;
                }
                $d = new Drawing();
                $d->setPath($path);
                [$lebar, $tinggi] = $tipe === 'before' ? [115, 100] : [200, 140];
                $d->setWidthAndHeight($lebar, $tinggi);
                $d->setCoordinates($sel);
                $d->setOffsetX(6 + ($i % 2) * ($lebar + 6));
                $d->setOffsetY(6 + intdiv($i, 2) * ($tinggi + 8));
                $d->setWorksheet($ws);
            }
        }

        // ---- Tampilan (hitam putih) ----
        $gaya = function (string $range, ?string $latar = null, bool $tengah = true) use ($ws) {
            $st = $ws->getStyle($range);
            if ($latar) {
                $st->getFill()->setFillType('solid')->getStartColor()->setARGB('FF' . $latar);
            }
            $st->getFont()->setBold(true);
            if ($tengah) {
                $st->getAlignment()->setHorizontal('center')->setVertical('center');
            }
        };

        $wb->getDefaultStyle()->getFont()->setName('Arial');
        $last = $e + 1;
        $ws->mergeCells("A{$last}:L{$last}");
        $ws->setCellValue("A{$last}", 'PT. FUJI SEAT INDONESIA');
        $gaya("A{$last}");
        $ws->getRowDimension($last)->setRowHeight(20);

        $gaya('J1:L1', 'F2F2F2');
        $gaya('J4:L4', 'F2F2F2');
        $gaya('A2:A4', 'F2F2F2', false);
        $gaya('C2:D4', 'F2F2F2', false);
        $ws->getStyle('E2')->getFont()->setSize(13);
        $ws->getStyle('A2:I4')->getAlignment()->setVertical('center')->setIndent(1);

        $s4 = $akhir + 2;
        foreach (['A6:B6', 'C6:H6', 'I6:L6', "A{$s4}:J{$s4}", "K{$s4}:L{$s4}"] as $judul) {
            $gaya($judul, 'D9D9D9', false);
            $ws->getStyle($judul)->getFont()->setSize(10);
            $ws->getStyle($judul)->getAlignment()->setVertical('center')->setIndent(1);
        }
        foreach ([6, $s4] as $baris) {
            $ws->getRowDimension($baris)->setRowHeight(24);
        }

        $gaya('C7:L7', 'F2F2F2');
        $gaya("C8:C{$akhir}");
        $gaya("I8:I{$akhir}");
        $ws->getStyle("D8:D{$akhir}")->getAlignment()->setHorizontal('center');
        $ws->getStyle("D8:H{$akhir}")->getAlignment()->setVertical('center');
        $ws->getStyle("H8:H{$akhir}")->getAlignment()->setHorizontal('center');
        $ws->getStyle("J8:L{$akhir}")->getAlignment()->setVertical('center')->setIndent(1);
        for ($i = 8; $i <= $akhir; $i++) {
            if ($ws->getCell("H{$i}")->getValue() === 'NG') {
                $gaya("H{$i}", 'BFBFBF');
            }
        }

        $sub = $b - 1;
        foreach (["A{$sub}:C{$sub}", "D{$sub}:G{$sub}", "H{$sub}:J{$sub}", "K{$sub}:L{$sub}", 'K' . ($b + 6)] as $kepala) {
            $gaya($kepala, 'F2F2F2');
        }
        $ws->getStyle("A{$b}:L{$e}")->getAlignment()->setIndent(1);

        // Bingkai tebal tiap bagian
        foreach (["A1:L4", "A6:B{$akhir}", "C6:H{$akhir}", "I6:L{$akhir}", "A{$s4}:J{$e}", "K{$s4}:L{$e}", "A1:L{$last}"] as $kotak) {
            $ws->getStyle($kotak)->getBorders()->getOutline()->setBorderStyle('medium')->getColor()->setARGB('FF000000');
        }

        $ws->setShowGridlines(false);
        $ws->getPageMargins()->setTop(0.3)->setBottom(0.3)->setLeft(0.25)->setRight(0.25);
        $ws->getPageSetup()->setHorizontalCentered(true);
        $ws->getPageSetup()->setPrintArea("A1:L{$last}");

        $ws->getPageSetup()->setOrientation('landscape')->setPaperSize(9)->setFitToWidth(1)->setFitToHeight(1);

        $nama = 'Report-' . str_replace(['/', '\\'], '-', (string) ($rrf->rrf_no ?? $rrf->id)) . '.xlsx';

        return MtcExcelHelper::unduh($wb, $nama);
    }
}