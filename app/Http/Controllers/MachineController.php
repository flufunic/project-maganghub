<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\MachineCategory;
use App\Models\MachineType;
use App\Services\LaporanMesinService;
use App\Support\QmosClient;
use App\Support\QmosSync;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use App\Services\Excel\FormalExcelTemplate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

class MachineController extends Controller
{
    private const FILTERS = ['divisi', 'kategori', 'zona', 'status', 'search'];

    private const WITH_TYPE = ['type:id,plant,no_asset,nama_alat,divisi,divisi_kode,machine_category_id', 'type.category:id,nama'];

    /* ---------------------------------------------------------------
     | QUERY UNIT (1 baris = 1 unit mesin, seperti QMOS)
     --------------------------------------------------------------- */
    private function unitQuery(array $f)
    {
        return Machine::query()
            ->join('machine_types as mt', 'mt.id', '=', 'machines.machine_type_id')
            ->leftJoin('machine_categories as mc', 'mc.id', '=', 'mt.machine_category_id')
            ->whereNull('mt.deleted_at')
            ->select('machines.*')
            ->when($f['divisi'] ?? null, fn ($q, $v) => $q->where('mt.divisi', $v))
            ->when($f['kategori'] ?? null, fn ($q, $v) => $q->where('mc.nama', $v))
            // zona: '-' = unit yang belum diberi zona
            ->when($f['zona'] ?? null, fn ($q, $v) => $v === '-'
                ? $q->whereNull('machines.zona')
                : $q->where('machines.zona', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $v === 'nonaktif'
                ? $q->where('machines.is_active', false)
                : $q->where('machines.is_active', true))
            ->when($f['search'] ?? null, fn ($q, $v) => $q->where(function ($q) use ($v) {
                $q->where('machines.no_kontrol', 'like', "%{$v}%")
                  ->orWhere('machines.nama_mesin', 'like', "%{$v}%")
                  ->orWhere('machines.tipe_mesin', 'like', "%{$v}%")
                  ->orWhere('machines.brand', 'like', "%{$v}%")
                  ->orWhere('mt.no_asset', 'like', "%{$v}%")
                  ->orWhere('mt.nama_alat', 'like', "%{$v}%");
            }));
    }

    /** Urutan: No. Aset (angka dulu, lalu yang bukan angka), lalu Urutan Aset */
    private function orderUnits($q)
    {
        return $q
            ->orderByRaw("CASE WHEN mt.no_asset REGEXP '^[0-9]+$' THEN 0 ELSE 1 END")
            ->orderByRaw('CAST(mt.no_asset AS UNSIGNED)')
            ->orderBy('mt.no_asset')
            ->orderBy('machines.urutan')
            ->orderBy('machines.no_kontrol');
    }

    private function unitRow(Machine $m): array
    {
        $t = $m->type;

        return [
            'id'               => $m->id,
            'no_kontrol'       => $m->no_kontrol,
            'nama_mesin'       => $m->nama_mesin ?: $t?->nama_alat,
            'tipe_mesin'       => $m->tipe_mesin,
            'brand'            => $m->brand,
            'post_no'          => $m->post_no,
            'line'             => $m->line,
            'placement_status' => $m->placement_status,
            'barcode'          => $m->barcode,
            'urutan'           => $m->urutan,
            'tahun'            => $m->tahun,
            'zona'             => $m->zona,
            'is_active'        => (bool) ($m->is_active ?? true),
            'no_asset'         => $t?->no_asset,
            'plant'            => $t?->plant,
            'divisi'           => $t?->divisi,
            'divisi_kode'      => $t?->divisi_kode,
            'kategori'         => $t?->category?->nama,
        ];
    }

    /* ---------------------------------------------------------------
     | DAFTAR
     --------------------------------------------------------------- */
    public function index(Request $request)
    {
        $filters = $request->only(self::FILTERS);
        $base    = $this->unitQuery($filters);

        return Inertia::render('Machines/Index', [
            'filters' => $filters,

            'stats' => fn () => [
                'jenis'      => (clone $base)->distinct()->count('machines.machine_type_id'),
                'tanpa_zona' => (clone $base)->whereNull('machines.zona')->count(),
                'nonaktif'   => (clone $base)->where('machines.is_active', false)->count(),
            ],

            'units' => function () use ($base) {
                $units = $this->orderUnits(clone $base)
                    ->with(self::WITH_TYPE)
                    ->paginate(25)
                    ->withQueryString();

                $units->getCollection()->transform(fn ($m) => $this->unitRow($m));

                return $units;
            },

            // hanya dihitung saat halaman dibuka pertama kali
            'zonaOptions' => fn () => collect(LaporanMesinService::zonaDivisi())
                ->map(fn ($nama, $kode) => ['kode' => (string) $kode, 'label' => "Zona {$kode} - {$nama}"])
                ->values(),

            'options' => fn () => [
                'divisi'   => MachineType::whereNotNull('divisi')->distinct()->orderBy('divisi')->pluck('divisi'),
                'kategori' => MachineCategory::orderBy('nama')->pluck('nama'),
            ],

            'divisiCounts' => fn () => Machine::query()
                ->join('machine_types as mt', 'mt.id', '=', 'machines.machine_type_id')
                ->whereNull('mt.deleted_at')
                ->whereNotNull('mt.divisi')
                ->selectRaw('mt.divisi as divisi, COUNT(*) as total')
                ->groupBy('mt.divisi')
                ->pluck('total', 'divisi'),
        ]);
    }

    /** (dipertahankan untuk kompatibilitas modal lama) */
    public function units(MachineType $type)
    {
        $type->load('category');
        $type->setAttribute('kategori', $type->category?->nama);
        $type->unsetRelation('category');

        return response()->json([
            'type'     => $type,
            'machines' => $type->machines()
                ->orderBy('urutan')
                ->orderBy('no_kontrol')
                ->get(['id', 'no_kontrol', 'barcode', 'zona', 'tahun',
                       'tipe_mesin', 'brand', 'post_no', 'line', 'placement_status', 'is_active']),
        ]);
    }

    /* ---------------------------------------------------------------
     | SINKRONISASI QMOS (tambah, update, dan hapus)
     --------------------------------------------------------------- */
    public function syncQmos(Request $request)
    {
        abort_unless($request->user()?->setaraAdmin(), 403);
        @set_time_limit(300);

        try {
            $rows = QmosClient::fetch();

            // hapus hanya kalau data dari API lengkap
            $lengkap = count($rows) > 0
                && (QmosClient::$lastTotal === null || count($rows) >= QmosClient::$lastTotal);

            $result = QmosSync::run($rows, prune: $lengkap);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'qmos' => 'Sinkron QMOS gagal: ' . $e->getMessage(),
            ]);
        }

        return back()
            ->with('success', "Sinkron QMOS selesai: {$result['units_new']} unit baru, {$result['units_updated']} diperbarui, {$result['pruned']} dihapus.")
            ->with('import_result', $result);
    }

    /* ---------------------------------------------------------------
     | EXPORT EXCEL (1 sheet, 1 baris = 1 unit, ikut filter aktif)
     --------------------------------------------------------------- */
    public function export(Request $request)
    {
        $units = $this->orderUnits($this->unitQuery($request->only(self::FILTERS)))
            ->with(self::WITH_TYPE)
            ->get();

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($request->user()?->name ?? 'Sistem')
            ->setTitle('Daftar Inventaris Mesin');
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $this->xlSheetUnits($spreadsheet->getActiveSheet(), $units, $request);

        $filename = 'daftar-mesin-' . now()->format('Ymd-His') . '.xlsx';

        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /* ---------- helper style Excel ---------- */
    private function xlFill(string $rgb): array
    {
        return ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rgb]];
    }

    private function xlBanner(Worksheet $sheet, string $title, string $subtitle, string $lastCol): void
    {
        $sheet->setCellValue('A1', $title);
        $sheet->mergeCells("A1:{$lastCol}1");
        $sheet->getStyle("A1:{$lastCol}1")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 16, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => $this->xlFill('0B1A4D'),
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'indent'     => 1,
            ],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(38);

        $sheet->setCellValue('A2', $subtitle);
        $sheet->mergeCells("A2:{$lastCol}2");
        $sheet->getStyle("A2:{$lastCol}2")->applyFromArray([
            'font'      => ['italic' => true, 'size' => 9, 'color' => ['rgb' => 'BFDBFE']],
            'fill'      => $this->xlFill('12328A'),
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'indent'     => 1,
            ],
        ]);
        $sheet->getRowDimension(2)->setRowHeight(20);
        $sheet->getRowDimension(3)->setRowHeight(10);
    }

    private function xlCard(Worksheet $sheet, string $from, string $to, string $label, $value, string $accent, int $valueSize = 18): void
    {
        $row = (int) preg_replace('/\D/', '', $from);
        $c1  = preg_replace('/\d/', '', $from);
        $c2  = preg_replace('/\d/', '', $to);
        $v   = $row + 1;

        $sheet->mergeCells("{$c1}{$row}:{$c2}{$row}");
        $sheet->mergeCells("{$c1}{$v}:{$c2}{$v}");
        $sheet->setCellValue("{$c1}{$row}", $label);
        $sheet->setCellValue("{$c1}{$v}", $value);

        $sheet->getStyle("{$c1}{$row}:{$c2}{$row}")->applyFromArray([
            'font'      => ['size' => 9, 'bold' => true, 'color' => ['rgb' => '000000']],
            'fill'      => $this->xlFill('F2F2F2'),
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);
        $sheet->getStyle("{$c1}{$v}:{$c2}{$v}")->applyFromArray([
            'font'      => ['size' => $valueSize, 'bold' => true, 'color' => ['rgb' => '000000']],
            'fill'      => $this->xlFill('FFFFFF'),
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);
        $sheet->getRowDimension($row)->setRowHeight(18);
        $sheet->getRowDimension($v)->setRowHeight(34);
    }

    private function xlPrint(Worksheet $sheet, int $repeatFrom, int $repeatTo, string $footer): void
    {
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToPage(true)
            ->setFitToWidth(1)
            ->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd($repeatFrom, $repeatTo);
        $sheet->getPageSetup()->setHorizontalCentered(true);
        $sheet->getPageMargins()->setTop(0.5)->setBottom(0.6)->setLeft(0.4)->setRight(0.4);
        $sheet->getHeaderFooter()->setOddFooter("&L&8{$footer}&R&8Halaman &P dari &N");
    }

    /* ---------- SHEET: DAFTAR MESIN (per unit) ---------- */
    private function xlSheetUnits(Worksheet $s, Collection $units, Request $request): void
    {
        $s->setTitle('Daftar Mesin');
        $s->getTabColor()->setRGB('1D4ED8');
        $s->setShowGridlines(false);
        $s->getSheetView()->setZoomScale(100);

        $heads  = ['No', 'Nomor Mesin', 'Nama Mesin', 'Tipe', 'No. Aset', 'Urutan Aset', 'Plant', 'Divisi', 'Kategori', 'Zona', 'Status'];
        $widths = [6, 28, 34, 12, 10, 11, 8, 18, 12, 10, 11];
        $last   = Coordinate::stringFromColumnIndex(count($heads)); // K

        foreach ($widths as $i => $w) {
            $s->getColumnDimensionByColumn($i + 1)->setWidth($w);
        }

        $filters = collect($request->only(self::FILTERS))
            ->filter()
            ->map(fn ($v, $k) => ucwords(str_replace('_', ' ', $k)) . ': ' . $v)
            ->implode('  |  ');

        $rCard = FormalExcelTemplate::applyHeader($s, count($heads), [
            'judul' => 'DAFTAR INVENTARIS MESIN',
            'subjudul' => 'Sumber data: QMOS  ·  Diexport ' . now()->translatedFormat('d F Y'),
            'no_dokumen' => 'FJI-MTC-INV-001',
            'tgl_terbit' => date('d-M-y'),
            'tgl_revisi' => '-',
            'revisi' => '-',
            'halaman' => '1/1',
        ], 1, true);

        $jenis    = $units->pluck('type.no_asset')->filter()->unique()->count();
        $kategori = $units->pluck('type.category.nama')->filter()->unique()->count();

        /* kartu ringkasan (baris 7-8) */
        $this->xlCard($s, "A{$rCard}", "B{$rCard}", 'TOTAL UNIT', $units->count(), '1D4ED8');
        $this->xlCard($s, "C{$rCard}", "C{$rCard}", 'NO. ASET', $jenis, '6D28D9');
        $this->xlCard($s, "D{$rCard}", "G{$rCard}", 'KATEGORI', $kategori, '059669');
        $this->xlCard($s, "H{$rCard}", "K{$rCard}", 'FILTER', $filters ?: 'Semua data', '475569', 9);
        $rGap = $rCard + 2;
        $s->getRowDimension($rGap)->setRowHeight(10);

        /* header kolom (baris 10) */
        $rHdr = $rGap + 1;
        $s->fromArray($heads, null, "A{$rHdr}");
        $s->getStyle("A{$rHdr}:{$last}{$rHdr}")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 10, 'color' => ['rgb' => '000000']],
            'fill'      => $this->xlFill('F2F2F2'),
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);
        $s->getRowDimension($rHdr)->setRowHeight(28);

        /* isi data */
        $first = $rHdr + 1;
        $r     = $first;

        if ($units->isEmpty()) {
            $s->setCellValue("A{$r}", 'Tidak ada data yang cocok dengan filter.');
            $s->mergeCells("A{$r}:{$last}{$r}");
            $s->getStyle("A{$r}")->applyFromArray([
                'font'      => ['italic' => true, 'color' => ['rgb' => '94A3B8']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $s->getRowDimension($r)->setRowHeight(34);
            $r++;
        }

        foreach ($units as $i => $m) {
            $t     = $m->type;
            $aktif = (bool) ($m->is_active ?? true);

            $s->fromArray([
                $i + 1,
                null, // B diisi sebagai teks di bawah (supaya "05" tidak jadi 5)
                $m->nama_mesin ?: $t?->nama_alat,
                $m->tipe_mesin,
                $t?->no_asset,
                $m->urutan,
                $t?->plant,
                $t?->divisi,
                $t?->category?->nama,
                $m->zona ?: '-',
                $aktif ? 'Aktif' : 'Nonaktif',
            ], null, "A{$r}");

            $s->setCellValueExplicit("B{$r}", (string) $m->no_kontrol, DataType::TYPE_STRING);

            $s->getStyle("K{$r}")->getFont()->setBold(true)->getColor()->setRGB($aktif ? '047857' : 'DC2626');

            if ($i % 2 === 1) {
                $s->getStyle("A{$r}:{$last}{$r}")->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F8FAFC');
            }

            $s->getRowDimension($r)->setRowHeight(22);
            $r++;
        }

        $end = $r - 1;

        /* baris total */
        $tot = $r;
        $s->setCellValue("A{$tot}", 'TOTAL');
        $s->mergeCells("A{$tot}:C{$tot}");
        $s->setCellValue("D{$tot}", $units->count() . ' unit  ·  ' . $jenis . ' no. aset');
        $s->mergeCells("D{$tot}:{$last}{$tot}");
        $s->getStyle("A{$tot}:{$last}{$tot}")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => '000000']],
            'fill'      => $this->xlFill('F2F2F2'),
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);
        $s->getStyle("D{$tot}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        $s->getRowDimension($tot)->setRowHeight(26);

        /* gaya isi tabel */
        $s->getStyle("A{$first}:{$last}{$end}")->applyFromArray([
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $s->getStyle("A{$first}:A{$end}")->getFont()->setBold(true)->getColor()->setRGB('000000');
        $s->getStyle("B{$first}:B{$end}")->getFont()->setName('Calibri')->setSize(10)->setBold(true)->getColor()->setRGB('000000');
        $s->getStyle("C{$first}:C{$end}")->getFont()->setBold(true)->getColor()->setRGB('000000');
        FormalExcelTemplate::applyBoxBorder($s, $rHdr, $tot, 1, count($heads));

        foreach (['A', 'D', 'E', 'F', 'G', 'I', 'J', 'K'] as $col) {
            $s->getStyle("{$col}{$first}:{$col}{$end}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach (['B', 'C', 'H'] as $col) {
            $s->getStyle("{$col}{$first}:{$col}{$end}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        }

        $s->freezePane('C' . $first);
        if ($units->isNotEmpty()) {
            $s->setAutoFilter("A{$rHdr}:{$last}{$end}");
        }

        $footerEnd = FormalExcelTemplate::applyFooter($s, $tot + 1, count($heads), [
            'approved_name' => 'Manager',
            'checked_name' => 'Supervisor',
            'issued_name' => 'Foreman',
        ]);

        $this->xlPrint($s, $rHdr, $rHdr, 'Daftar Inventaris Mesin');
        $s->getPageSetup()->setPrintArea("A1:{$last}{$footerEnd}");
    }

    /* ---------------------------------------------------------------
     | PRINT QR  (barcode = qr_content dari QMOS)
     --------------------------------------------------------------- */
    public function printBarcodes(Request $request)
    {
        $data = $request->validate([
            'type_id' => 'nullable|integer',
            'ids'     => 'nullable|array',
            'ids.*'   => 'integer',
        ]);

        abort_if(empty($data['type_id']) && empty($data['ids']), 422, 'Tidak ada unit yang dipilih.');

        $machines = $this->orderUnits($this->unitQuery([]))
            ->when(!empty($data['type_id']), fn ($q) => $q->where('machines.machine_type_id', $data['type_id']))
            ->when(!empty($data['ids']), fn ($q) => $q->whereIn('machines.id', $data['ids']))
            ->with('type')
            ->get();

        return Inertia::render('Machines/PrintBarcodes', ['machines' => $machines]);
    }

        /**
     * Data label untuk cetak langsung dari halaman daftar (tanpa tab baru).
     * Dipakai "Cetak QR terpilih" supaya bisa lintas halaman pagination.
     */
    public function labels(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1',
            'ids.*' => 'integer',
        ]);

        $units = $this->orderUnits($this->unitQuery([]))
            ->whereIn('machines.id', $data['ids'])
            ->with(self::WITH_TYPE)
            ->get()
            ->map(fn ($m) => $this->unitRow($m))
            ->values();

        return response()->json($units);
    }

    /**
     * Set zona banyak unit:
     *  - ids          : unit terpilih
     *  - type_id      : semua unit satu jenis
     *  - semua_hasil  : semua unit hasil filter ("filter" = filter yang sedang aktif)
     * zona kosong = hapus zona.
     */
    public function setZona(Request $request)
    {
        abort_unless($request->user()?->setaraAdmin(), 403);

        $data = $request->validate([
            'zona'        => ['nullable', Rule::in(array_map('strval', array_keys(LaporanMesinService::zonaDivisi())))],
            'type_id'     => 'nullable|integer|exists:machine_types,id',
            'ids'         => 'nullable|array',
            'ids.*'       => 'integer',
            'semua_hasil' => 'nullable|boolean',
            'filter'      => 'nullable|array',
            'divisi'      => 'nullable|string|max:100',
        ]);

        abort_if(
            empty($data['type_id']) && empty($data['ids']) && empty($data['semua_hasil']) && empty($data['divisi']),
            422,
            'Tidak ada unit yang dipilih.'
        );

        $q = Machine::query();

        if (!empty($data['divisi'])) {
            // semua unit dalam satu divisi (tanpa terpengaruh filter di layar)
            $q->whereIn('id', $this->unitQuery(['divisi' => $data['divisi']])->pluck('machines.id'));
        } elseif (!empty($data['semua_hasil'])) {
            $q->whereIn('id', $this->unitQuery($data['filter'] ?? [])->pluck('machines.id'));
        } else {
            $q->when(!empty($data['type_id']), fn ($x) => $x->where('machine_type_id', $data['type_id']))
            ->when(!empty($data['ids']), fn ($x) => $x->whereIn('id', $data['ids']));
        }

        $n = $q->update(['zona' => ($data['zona'] ?? null) ?: null]);

        if ($request->expectsJson()) {
            return response()->json(['updated' => $n]);
        }

        return back()->with('success', "{$n} unit diset ke " . (!empty($data['zona']) ? "Zona {$data['zona']}" : 'tanpa zona') . '.');
    }

    public function printAll(Request $request)
    {
        $machines = $this->orderUnits($this->unitQuery($request->only(self::FILTERS)))
            ->with('type:id,nama_alat,no_asset,divisi')
            ->get();

        return Inertia::render('Machines/PrintBarcodes', ['machines' => $machines]);
    }
}