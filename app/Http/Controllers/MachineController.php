<?php

namespace App\Http\Controllers;

use App\Models\Machine;
use App\Models\MachineCategory;
use App\Models\MachineType;
use App\Support\QmosClient;
use App\Support\QmosSync;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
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
    private const FILTERS = ['divisi', 'zona', 'search'];

    /* ---------------------------------------------------------------
     | DAFTAR
     --------------------------------------------------------------- */
    private function typeQuery(Request $request)
    {
        return MachineType::query()
            ->when($request->divisi, fn ($q, $v) => $q->where('divisi', $v))
            // zona: jenis yang punya minimal 1 unit di zona itu; '-' = ada unit yang belum diberi zona
            ->when($request->zona, fn ($q, $v) => $q->whereHas('machines', fn ($m) => $v === '-'
                ? $m->whereNull('zona')
                : $m->where('zona', $v)))
            // No. Mesin
            ->when($request->search, fn ($q, $v) => $q->where(function ($q) use ($v) {
                $q->where('no_kontrol_raw', 'like', "%{$v}%")
                  ->orWhereHas('machines', fn ($m) => $m->where('no_kontrol', 'like', "%{$v}%"));
            }));
    }

    /** ringkasan zona per jenis: [type_id => [{zona:'3', n:20}, {zona:null, n:5}]] */
    private function zonaRingkas($typeIds)
    {
        return Machine::whereIn('machine_type_id', $typeIds)
            ->selectRaw('machine_type_id, zona, COUNT(*) as n')
            ->groupBy('machine_type_id', 'zona')
            ->get()
            ->groupBy('machine_type_id')
            ->map(fn ($rows) => $rows
                ->map(fn ($r) => ['zona' => $r->zona, 'n' => (int) $r->n])
                ->values());
    }

    public function index(Request $request)
    {
        $types = $this->typeQuery($request)
            ->with('category')
            ->withCount('machines')
            ->orderBy('divisi')
            ->orderBy('id') // urutan masuk = urutan QMOS
            ->paginate(25)
            ->withQueryString();

        $ringkas = $this->zonaRingkas($types->pluck('id'));

        $types->getCollection()->transform(function ($t) use ($ringkas) {
            $t->setAttribute('kategori', $t->category?->nama); // frontend baca t.kategori
            $t->unsetRelation('category');
            $t->zona_ringkas = $ringkas[$t->id] ?? collect();

            return $t;
        });

        $opt = fn (string $col) => MachineType::whereNotNull($col)
            ->distinct()->orderBy($col)->pluck($col);

        return Inertia::render('Machines/Index', [
            'types'       => $types,
            'filters'     => $request->only(self::FILTERS),
            'zonaOptions' => collect(config('mtc.zona_divisi', []))
                ->map(fn ($nama, $kode) => ['kode' => (string) $kode, 'label' => "Zona {$kode} - {$nama}"])
                ->values(),
            'options'     => [
                'divisi' => $opt('divisi'),
            ],
        ]);
    }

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
                ->get(['id', 'no_kontrol', 'barcode', 'zona', 'tahun']),
        ]);
    }

    /* ---------------------------------------------------------------
     | SINKRONISASI QMOS
     --------------------------------------------------------------- */
    private function ringkasan(array $r): string
    {
        return "Sinkron QMOS selesai: {$r['units_new']} unit baru, {$r['units_updated']} unit diperbarui, {$r['types_new']} jenis baru.";
    }

    /** Tarik data dari API QMOS */
    public function syncQmos(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        @set_time_limit(300);

        try {
            $result = QmosSync::run(QmosClient::fetch());
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'qmos' => 'Sinkron QMOS gagal: ' . $e->getMessage(),
            ]);
        }

        return back()
            ->with('success', $this->ringkasan($result))
            ->with('import_result', $result);
    }

    /** Import file CSV hasil export QMOS (cadangan selama API belum tersambung) */
    public function importCsv(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);
        @set_time_limit(300);

        $request->validate(['file' => ['required', 'file', 'max:10240']]);

        $file = $request->file('file');

        if (!in_array(strtolower($file->getClientOriginalExtension()), ['csv', 'txt'], true)) {
            throw ValidationException::withMessages(['file' => 'File harus berformat .csv']);
        }

        try {
            $result = QmosSync::run(QmosSync::readCsv($file->getRealPath()));
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages([
                'file' => 'Import CSV gagal: ' . $e->getMessage(),
            ]);
        }

        return back()
            ->with('success', $this->ringkasan($result))
            ->with('import_result', $result);
    }

    /* ---------------------------------------------------------------
     | EXPORT EXCEL (1 sheet, ikut filter yang sedang aktif)
     --------------------------------------------------------------- */
    public function export(Request $request)
    {
        $types = $this->typeQuery($request)
            ->with('category')
            ->withCount('machines')
            ->orderBy('divisi')
            ->orderBy('id')
            ->get();

        $ringkas = $this->zonaRingkas($types->pluck('id'));

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator($request->user()?->name ?? 'Sistem')
            ->setTitle('Daftar Inventaris Mesin');
        $spreadsheet->getDefaultStyle()->getFont()->setName('Calibri')->setSize(10);

        $this->xlSheetTypes($spreadsheet->getActiveSheet(), $types, $ringkas, $request);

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

    /** Kartu ringkasan: label di baris $from, nilai di baris di bawahnya */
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
            'font'      => ['size' => 9, 'bold' => true, 'color' => ['rgb' => '64748B']],
            'fill'      => $this->xlFill('F1F5F9'),
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders'   => ['top' => ['borderStyle' => Border::BORDER_THICK, 'color' => ['rgb' => $accent]]],
        ]);
        $sheet->getStyle("{$c1}{$v}:{$c2}{$v}")->applyFromArray([
            'font'      => ['size' => $valueSize, 'bold' => true, 'color' => ['rgb' => $accent]],
            'fill'      => $this->xlFill('F1F5F9'),
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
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

    /* ---------- SHEET: DAFTAR MESIN ---------- */
    private function xlSheetTypes(Worksheet $s, Collection $types, Collection $ringkas, Request $request): void
    {
        $s->setTitle('Daftar Mesin');
        $s->getTabColor()->setRGB('1D4ED8');
        $s->setShowGridlines(false);
        $s->getSheetView()->setZoomScale(100);

        // A No | B Divisi | C Kategori | D Nama Alat | E No. Asset | F Qty | G No. Mesin | H Zona
        $heads  = ['No', 'Divisi', 'Kategori', 'Nama Alat', 'No. Asset', 'Qty', 'No. Mesin (QMOS)', 'Zona'];
        $widths = [6, 18, 12, 34, 11, 8, 42, 28];
        $last   = Coordinate::stringFromColumnIndex(count($heads)); // H

        foreach ($widths as $i => $w) {
            $s->getColumnDimensionByColumn($i + 1)->setWidth($w);
        }

        $filters = collect($request->only(self::FILTERS))
            ->filter()
            ->map(fn ($v, $k) => ucwords(str_replace('_', ' ', $k)) . ': ' . $v)
            ->implode('  |  ');

        $this->xlBanner(
            $s,
            'DAFTAR INVENTARIS MESIN',
            'Sumber data: QMOS  ·  Diexport ' . now()->translatedFormat('d F Y'),
            $last
        );

        /* kartu ringkasan (baris 4-5) */
        $this->xlCard($s, 'A4', 'C4', 'JENIS MESIN', $types->count(), '1D4ED8');
        $this->xlCard($s, 'D4', 'D4', 'TOTAL UNIT', (int) $types->sum('machines_count'), '6D28D9');
        $this->xlCard($s, 'E4', 'F4', 'KATEGORI', $types->pluck('category.nama')->filter()->unique()->count(), '059669');
        $this->xlCard($s, 'G4', 'H4', 'FILTER', $filters ?: 'Semua data', '475569', 9);
        $s->getRowDimension(6)->setRowHeight(10);

        /* header kolom (baris 8) */
        $s->fromArray($heads, null, 'A8');
        $s->getStyle("A8:{$last}8")->applyFromArray([
            'font'      => ['bold' => true, 'size' => 10, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => $this->xlFill('1E3A8A'),
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical'   => Alignment::VERTICAL_CENTER,
                'wrapText'   => true,
            ],
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']]],
        ]);
        $s->getRowDimension(8)->setRowHeight(28);

        /* isi data */
        $first = 9;
        $r     = $first;

        if ($types->isEmpty()) {
            $s->setCellValue("A{$r}", 'Tidak ada data yang cocok dengan filter.');
            $s->mergeCells("A{$r}:{$last}{$r}");
            $s->getStyle("A{$r}")->applyFromArray([
                'font'      => ['italic' => true, 'color' => ['rgb' => '94A3B8']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ]);
            $s->getRowDimension($r)->setRowHeight(34);
            $r++;
        }

        foreach ($types as $i => $t) {
            $zona = collect($ringkas[$t->id] ?? [])
                ->map(fn ($z) => ($z['zona'] ? "Z{$z['zona']}" : 'Belum') . ': ' . $z['n'])
                ->implode('  ·  ');

            $s->fromArray([
                $i + 1, $t->divisi, $t->category?->nama, $t->nama_alat, $t->no_asset,
                (int) $t->machines_count, $t->no_kontrol_raw, $zona,
            ], null, "A{$r}");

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
        $s->mergeCells("A{$tot}:E{$tot}");
        $s->setCellValue("F{$tot}", "=SUM(F{$first}:F{$end})");
        $s->setCellValue("G{$tot}", $types->count() . ' jenis mesin  ·  ' . (int) $types->sum('machines_count') . ' unit');
        $s->mergeCells("G{$tot}:{$last}{$tot}");
        $s->getStyle("A{$tot}:{$last}{$tot}")->applyFromArray([
            'font'      => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill'      => $this->xlFill('0B1A4D'),
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $s->getStyle("G{$tot}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        $s->getRowDimension($tot)->setRowHeight(26);

        /* gaya isi tabel */
        $s->getStyle("A{$first}:{$last}{$end}")->applyFromArray([
            'borders'   => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E2E8F0']]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $s->getStyle("A{$first}:A{$end}")->getFont()->setBold(true)->getColor()->setRGB('94A3B8');
        $s->getStyle("D{$first}:D{$end}")->getFont()->setBold(true)->getColor()->setRGB('0F172A');
        $s->getStyle("F{$first}:F{$end}")->getFont()->setBold(true)->getColor()->setRGB('1D4ED8');
        $s->getStyle("G{$first}:G{$end}")->getFont()->setName('Consolas')->setSize(9);

        foreach (['A', 'C', 'E', 'F'] as $col) {
            $s->getStyle("{$col}{$first}:{$col}{$end}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }
        foreach (['B', 'D', 'G', 'H'] as $col) {
            $s->getStyle("{$col}{$first}:{$col}{$end}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        }

        $s->freezePane('E9');
        if ($types->isNotEmpty()) {
            $s->setAutoFilter("A8:{$last}{$end}");
        }

        $this->xlPrint($s, 7, 8, 'Daftar Inventaris Mesin');
    }

    /* ---------------------------------------------------------------
     | PRINT QR  (barcode = barcode dari QMOS)
     --------------------------------------------------------------- */
    public function printBarcodes(Request $request)
    {
        $data = $request->validate([
            'type_id' => 'nullable|integer',
            'ids'     => 'nullable|array',
            'ids.*'   => 'integer',
        ]);

        abort_if(empty($data['type_id']) && empty($data['ids']), 422, 'Tidak ada unit yang dipilih.');

        $machines = Machine::with('type')
            ->when(!empty($data['type_id']), fn ($q) => $q->where('machine_type_id', $data['type_id']))
            ->when(!empty($data['ids']), fn ($q) => $q->whereIn('id', $data['ids']))
            ->orderBy('machine_type_id')
            ->orderBy('urutan')
            ->orderBy('no_kontrol')
            ->get();

        return Inertia::render('Machines/PrintBarcodes', ['machines' => $machines]);
    }

    /** Set zona banyak unit: per jenis mesin (type_id) dan/atau unit terpilih (ids). zona kosong = hapus. */
    public function setZona(Request $request)
    {
        abort_unless($request->user()?->role === 'admin', 403);

        $data = $request->validate([
            'zona'    => ['nullable', Rule::in(array_map('strval', array_keys(config('mtc.zona_divisi', []))))],
            'type_id' => 'nullable|integer|exists:machine_types,id',
            'ids'     => 'nullable|array',
            'ids.*'   => 'integer',
        ]);

        abort_if(empty($data['type_id']) && empty($data['ids']), 422, 'Tidak ada unit yang dipilih.');

        $n = Machine::query()
            ->when(!empty($data['type_id']), fn ($q) => $q->where('machine_type_id', $data['type_id']))
            ->when(!empty($data['ids']), fn ($q) => $q->whereIn('id', $data['ids']))
            ->update(['zona' => $data['zona'] ?: null]);

        if ($request->expectsJson()) {
            return response()->json(['updated' => $n]);
        }

        return back()->with('success', "{$n} unit diset ke " . ($data['zona'] ? "Zona {$data['zona']}" : 'tanpa zona') . '.');
    }

    public function printAll(Request $request)
    {
        $machines = Machine::with('type:id,nama_alat,no_asset,divisi')
            ->whereIn('machine_type_id', $this->typeQuery($request)->select('machine_types.id'))
            ->when($request->zona, fn ($q, $v) => $v === '-' ? $q->whereNull('zona') : $q->where('zona', $v))
            ->when($request->search, fn ($q, $v) => $q->where('no_kontrol', 'like', "%{$v}%"))
            ->orderBy('machine_type_id')
            ->orderBy('urutan')
            ->orderBy('no_kontrol')
            ->get();

        return Inertia::render('Machines/PrintBarcodes', ['machines' => $machines]);
    }
}