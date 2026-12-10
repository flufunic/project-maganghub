import React, { memo, useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Head } from '@inertiajs/react';
import PageBackground from '@/Components/PageBackground';
import { QmosQr, qrValueOf } from '@/Components/QrLabel';
import {
    ArrowLeft, Check, CheckCheck, Copy, Download, Layers,
    Maximize2, Printer, QrCode, Search, SearchX, X,
} from 'lucide-react';

const NAVY = '#0a1a4d';

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-sm';

/* ukuran label cetak (mm): 4 kolom x 5 baris per A4 */
const CARD_W = 44;
const CARD_H = 50;
const GAP = 6;
const QR_MM = 31;

/* jumlah kartu yang digambar di layar per tahap */
const PAGE_SIZE = 24;

/* ---------- field mesin (fungsi murni, di luar komponen) ---------- */
const namaAlat = (m) => m.nama_mesin || m.type?.nama_alat || 'Lainnya';
const divisiOf = (m) => m.type?.divisi ?? '-';
const assetOf = (m) => m.type?.no_asset ?? '-';
const noKontrol = (m) => m.no_kontrol ?? '-';
const tipeMesinOf = (m) => m.tipe_mesin || '';

/* Bingkai pemindai: empat sudut di sekeliling QR */
function ScanFrame({ children, className = '' }) {
    const corner = 'absolute h-4 w-4 border-blue-500 print:hidden';
    return (
        <div className={`relative ${className}`}>
            <span className={`${corner} left-0 top-0 rounded-tl-lg border-l-[3px] border-t-[3px]`} />
            <span className={`${corner} right-0 top-0 rounded-tr-lg border-r-[3px] border-t-[3px]`} />
            <span className={`${corner} bottom-0 left-0 rounded-bl-lg border-b-[3px] border-l-[3px]`} />
            <span className={`${corner} bottom-0 right-0 rounded-br-lg border-b-[3px] border-r-[3px]`} />
            {children}
        </div>
    );
}

/* Baris info kecil: label di kiri, nilai di kanan */
function InfoRow({ label, value, mono = false }) {
    return (
        <div className="flex items-start justify-between gap-3 px-3 py-1.5 text-left">
            <span className="shrink-0 text-[11px] font-semibold text-slate-400">{label}</span>
            <span
                className={`min-w-0 break-words text-right text-xs font-bold text-slate-800 ${
                    mono ? 'font-mono' : ''
                }`}
            >
                {value}
            </span>
        </div>
    );
}

/* Satu kartu mesin. Di-memo: centang / ketik pencarian tidak menggambar ulang QR kartu lain. */
const MachineCard = memo(function MachineCard({ m, isSel, onToggle, onZoom, onCopy }) {
    return (
        <article
            className={`relative flex flex-col items-center overflow-hidden rounded-2xl border bg-white px-5 pb-4 pt-6 text-center transition-opacity duration-150 ${
                isSel
                    ? 'border-blue-300 shadow-md ring-2 ring-blue-500/20'
                    : 'border-slate-200 opacity-70 shadow-sm hover:opacity-100'
            }`}
        >
            <span
                className={`absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r ${
                    isSel ? 'from-blue-500 via-indigo-500 to-cyan-400' : 'from-slate-200 to-slate-200'
                }`}
            />

            <button
                type="button"
                onClick={() => onToggle(m.id)}
                aria-label={isSel ? 'Batal pilih' : 'Pilih'}
                aria-pressed={isSel}
                className={`absolute left-3.5 top-4 flex h-6 w-6 cursor-pointer items-center justify-center rounded-lg border-2 active:scale-90 ${
                    isSel
                        ? 'border-blue-600 bg-gradient-to-br from-blue-500 to-indigo-600 text-white'
                        : 'border-slate-300 bg-white text-transparent hover:border-blue-400'
                }`}
            >
                <Check className="h-3.5 w-3.5" strokeWidth={3.5} />
            </button>

            <span className="max-w-full truncate rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-600">
                {namaAlat(m)}
            </span>

            <h2 className="mb-4 mt-2 break-all font-mono text-base font-extrabold tracking-tight text-slate-900">
                {noKontrol(m)}
            </h2>

            <button
                type="button"
                onClick={() => onZoom(m)}
                aria-label={`Perbesar QR ${noKontrol(m)}`}
                className="group/qr relative cursor-zoom-in rounded-2xl bg-slate-50 p-4"
            >
                <ScanFrame>
                    <div className="rounded-xl bg-white p-2.5 shadow-sm">
                        <div className="h-[140px] w-[140px]">
                            <QmosQr value={qrValueOf(m)} />
                        </div>
                    </div>
                </ScanFrame>

                <span className="pointer-events-none absolute inset-0 flex items-center justify-center rounded-2xl bg-slate-900/0 text-white opacity-0 transition-opacity duration-150 group-hover/qr:bg-slate-900/40 group-hover/qr:opacity-100">
                    <Maximize2 className="h-6 w-6" />
                </span>
            </button>

            {/* INFO MESIN */}
            <div className="mt-3.5 w-full divide-y divide-slate-100 rounded-xl border border-slate-100 bg-slate-50/70">
                <InfoRow label="Nama Alat" value={namaAlat(m)} />
                {tipeMesinOf(m) && <InfoRow label="Tipe" value={tipeMesinOf(m)} mono />}
                <InfoRow label="Divisi" value={divisiOf(m)} />
                <InfoRow label="No. Asset" value={assetOf(m)} />
                <InfoRow label="No. Mesin" value={noKontrol(m)} mono />
            </div>

            <div className="mt-3 flex w-full items-center justify-center gap-1.5 border-t border-slate-100 pt-3">
                <button
                    type="button"
                    onClick={() => onCopy(m)}
                    className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition-colors hover:bg-blue-50 hover:text-blue-700 active:scale-95"
                >
                    <Copy className="h-3.5 w-3.5" /> Salin kode
                </button>
                <span className="h-4 w-px bg-slate-200" />
                <button
                    type="button"
                    onClick={() => onZoom(m)}
                    className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2.5 py-1.5 text-xs font-semibold text-slate-500 transition-colors hover:bg-blue-50 hover:text-blue-700 active:scale-95"
                >
                    <Maximize2 className="h-3.5 w-3.5" /> Perbesar
                </button>
            </div>
        </article>
    );
});

export default function PrintBarcodes({ machines = [] }) {
    const [query, setQuery] = useState('');
    const [tipe, setTipe] = useState('all');
    const [selected, setSelected] = useState(() => new Set(machines.map((m) => m.id)));
    const [limit, setLimit] = useState(PAGE_SIZE);
    const [printing, setPrinting] = useState(false); // area cetak hanya dirender saat true
    const [printOnly, setPrintOnly] = useState(null);
    const [preview, setPreview] = useState(null);
    const [confirmOpen, setConfirmOpen] = useState(false);
    const [toast, setToast] = useState(null);
    const toastTimer = useRef(null);
    const qrRef = useRef(null);

    /* ---------- derived ---------- */
    const tipeCounts = useMemo(() => {
        const map = new Map();
        machines.forEach((m) => {
            const k = namaAlat(m);
            map.set(k, (map.get(k) ?? 0) + 1);
        });
        return map;
    }, [machines]);

    const tipeList = useMemo(() => ['all', ...tipeCounts.keys()], [tipeCounts]);

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        return machines.filter((m) => {
            const okTipe = tipe === 'all' || namaAlat(m) === tipe;
            const okQuery =
                !q ||
                String(m.no_kontrol ?? '').toLowerCase().includes(q) ||
                qrValueOf(m).toLowerCase().includes(q) ||
                String(divisiOf(m)).toLowerCase().includes(q) ||
                String(assetOf(m)).toLowerCase().includes(q) ||
                String(tipeMesinOf(m)).toLowerCase().includes(q) ||
                namaAlat(m).toLowerCase().includes(q);
            return okTipe && okQuery;
        });
    }, [machines, query, tipe]);

    const visible = useMemo(() => filtered.slice(0, limit), [filtered, limit]);

    const selectedList = useMemo(() => machines.filter((m) => selected.has(m.id)), [machines, selected]);
    const selectedCount = selectedList.length;
    const allFilteredSelected = filtered.length > 0 && filtered.every((m) => selected.has(m.id));

    // yang dicetak: satu mesin (dari preview) atau semua yang dipilih. Kosong kalau tidak sedang print.
    const toPrint = useMemo(() => {
        if (!printing) return [];
        return printOnly !== null ? machines.filter((m) => m.id === printOnly) : selectedList;
    }, [printing, printOnly, machines, selectedList]);

    const stats = [
        { label: 'Total mesin', value: machines.length, hint: `${tipeCounts.size} tipe alat`, icon: Layers, bar: 'from-blue-500 to-indigo-600', soft: 'bg-blue-50 text-blue-600' },
        { label: 'Dipilih untuk cetak', value: selectedCount, hint: `dari ${machines.length} mesin`, icon: CheckCheck, bar: 'from-emerald-400 to-green-600', soft: 'bg-emerald-50 text-emerald-600' },
        { label: 'Sedang ditampilkan', value: filtered.length, hint: tipe === 'all' ? 'Semua tipe' : tipe, icon: QrCode, bar: 'from-violet-500 to-purple-600', soft: 'bg-violet-50 text-violet-600' },
    ];

    /* ---------- actions ---------- */
    const showToast = useCallback((message, type = 'success') => {
        clearTimeout(toastTimer.current);
        setToast({ message, type, id: Date.now() });
        toastTimer.current = setTimeout(() => setToast(null), 2600);
    }, []);

    const toggleOne = useCallback((id) => {
        setSelected((prev) => {
            const next = new Set(prev);
            next.has(id) ? next.delete(id) : next.add(id);
            return next;
        });
    }, []);

    const toggleAllFiltered = () =>
        setSelected((prev) => {
            const next = new Set(prev);
            if (allFilteredSelected) filtered.forEach((m) => next.delete(m.id));
            else filtered.forEach((m) => next.add(m.id));
            return next;
        });

    const copyCode = useCallback(
        async (m) => {
            try {
                await navigator.clipboard.writeText(qrValueOf(m));
                showToast(`Kode ${noKontrol(m)} disalin`);
            } catch {
                showToast('Gagal menyalin kode', 'error');
            }
        },
        [showToast]
    );

    const zoom = useCallback((m) => setPreview(m), []);

    const downloadSvg = (m) => {
        const svg = qrRef.current?.querySelector('svg');
        if (!svg) return;
        const blob = new Blob([new XMLSerializer().serializeToString(svg)], { type: 'image/svg+xml' });
        const href = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = href;
        a.download = `qr-${String(noKontrol(m)).replace(/[\\/]/g, '-')}.svg`;
        a.click();
        URL.revokeObjectURL(href);
        showToast('QR berhasil diunduh');
    };

    const requestPrint = () => {
        if (selectedCount === 0) {
            showToast('Pilih minimal satu mesin untuk dicetak', 'error');
            return;
        }
        setConfirmOpen(true);
    };

    // area cetak baru dirender di sini; window.print() dipanggil oleh effect setelah render selesai
    const doPrint = () => {
        setConfirmOpen(false);
        setPreview(null);
        setPrintOnly(null);
        setPrinting(true);
    };

    const printOne = (m) => {
        setPreview(null);
        setPrintOnly(m.id);
        setPrinting(true);
    };

    useEffect(() => {
        if (!printing) return;
        const t = setTimeout(() => window.print(), 400);
        return () => clearTimeout(t);
    }, [printing]);

    /* ---------- reset batas tampilan saat filter berubah ---------- */
    useEffect(() => {
        setLimit(PAGE_SIZE);
    }, [query, tipe]);

    /* ---------- esc, afterprint ---------- */
    useEffect(() => {
        const onKey = (e) => {
            if (e.key === 'Escape') {
                setConfirmOpen(false);
                setPreview(null);
            }
        };
        const onAfterPrint = () => {
            setPrinting(false);
            setPrintOnly(null);
        };

        window.addEventListener('keydown', onKey);
        window.addEventListener('afterprint', onAfterPrint);
        return () => {
            window.removeEventListener('keydown', onKey);
            window.removeEventListener('afterprint', onAfterPrint);
        };
    }, []);

    /* ---------- scroll lock saat modal terbuka ---------- */
    useEffect(() => {
        document.body.style.overflow = preview || confirmOpen ? 'hidden' : '';
        return () => { document.body.style.overflow = ''; };
    }, [preview, confirmOpen]);

    useEffect(() => () => clearTimeout(toastTimer.current), []);

    return (
        <>
            <Head title="Cetak QR Mesin" />

            <style>{`
                @keyframes bc-fade { from { opacity: 0 } to { opacity: 1 } }
                @keyframes bc-pop { from { opacity: 0; transform: translateY(12px) scale(.97) } to { opacity: 1; transform: none } }
                @keyframes bc-icon { 0% { transform: scale(.6); opacity: 0 } 100% { transform: none; opacity: 1 } }
                @keyframes bc-toast { from { opacity: 0; transform: translate(-50%, 12px) } to { opacity: 1; transform: translate(-50%, 0) } }
                @keyframes bc-bar { from { transform: scaleX(1) } to { transform: scaleX(0) } }

                .bc-fade { animation: bc-fade .2s ease-out both }
                .bc-pop { animation: bc-pop .25s cubic-bezier(.22,1,.36,1) both }
                .bc-icon { animation: bc-icon .3s .05s cubic-bezier(.22,1,.36,1) both }
                .bc-toast { animation: bc-toast .25s cubic-bezier(.22,1,.36,1) both }
                .bc-bar { transform-origin: left; animation: bc-bar 2.6s linear forwards }

                @media (prefers-reduced-motion: reduce) {
                    .bc-fade, .bc-pop, .bc-icon, .bc-toast, .bc-bar { animation: none !important }
                }
                @media print {
                    @page { size: A4; margin: 8mm }
                    body { background: #fff !important }
                    * { -webkit-print-color-adjust: exact; print-color-adjust: exact }
                }
            `}</style>

            <div className="relative min-h-screen overflow-x-clip bg-slate-50 text-slate-800 print:bg-white">
                <PageBackground />

                {/* ================= HEADER ================= */}
                <header className="sticky top-0 z-30 bg-gradient-to-r from-[#061033] via-[#0b1d57] to-[#12328a] shadow-md print:hidden">
                    <div className="mx-auto flex w-full max-w-6xl items-center justify-between gap-3 px-4 py-3 sm:px-6">
                        <div className="flex min-w-0 items-center gap-3">
                            <button
                                type="button"
                                onClick={() => (window.history.length > 1 ? window.history.back() : window.close())}
                                aria-label="Kembali"
                                className="flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-white/15 bg-white/10 text-white transition-colors hover:bg-white/20 active:scale-95"
                            >
                                <ArrowLeft className="h-5 w-5" />
                            </button>

                            <div className="min-w-0">
                                <h1 className="truncate text-base font-semibold tracking-tight text-white sm:text-lg">QR Mesin</h1>
                                <p className="truncate text-xs text-blue-200/80">Label QR sesuai QR code QMOS</p>
                            </div>
                        </div>

                        <button
                            type="button"
                            onClick={requestPrint}
                            className="inline-flex h-10 shrink-0 cursor-pointer items-center gap-2 rounded-xl bg-white px-4 text-sm font-semibold text-[#0b1d57] shadow-md transition-opacity hover:opacity-90 active:scale-[.97]"
                        >
                            <Printer className="h-4 w-4" />
                            <span>Cetak</span>
                            <span className="rounded-md bg-blue-600 px-1.5 py-0.5 text-xs font-bold tabular-nums text-white">
                                {selectedCount}
                            </span>
                        </button>
                    </div>

                    <div className="h-[3px] bg-gradient-to-r from-blue-400 via-violet-400 via-cyan-300 to-blue-400" />
                </header>

                <main className="mx-auto max-w-6xl px-4 py-6 sm:px-6 print:hidden">
                    {/* ================= STAT ================= */}
                    <section className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                        {stats.map((s) => {
                            const Icon = s.icon;
                            return (
                                <div key={s.label} className={`relative overflow-hidden p-4 ${card}`}>
                                    <span className={`absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r ${s.bar}`} />
                                    <div className="flex items-center justify-between gap-3">
                                        <div className="min-w-0">
                                            <p className="text-xs font-medium text-slate-500">{s.label}</p>
                                            <p className="mt-1.5 text-2xl font-bold tracking-tight tabular-nums text-slate-900">
                                                {s.value}
                                            </p>
                                            <p className="mt-0.5 truncate text-[11px] text-slate-400">{s.hint}</p>
                                        </div>
                                        <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ${s.soft}`}>
                                            <Icon className="h-5 w-5" />
                                        </span>
                                    </div>
                                </div>
                            );
                        })}
                    </section>

                    {/* ================= TOOLBAR ================= */}
                    <section className={`mb-5 space-y-4 p-4 sm:p-5 ${card}`}>
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <div className="relative flex-1">
                                <Search className="pointer-events-none absolute left-3.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    value={query}
                                    onChange={(e) => setQuery(e.target.value)}
                                    placeholder="Cari nama alat, divisi, asset, tipe, atau no mesin..."
                                    className="h-11 w-full rounded-xl border border-slate-200 bg-slate-50 pl-10 pr-10 text-sm text-slate-800 outline-none transition-colors placeholder:text-slate-400 hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10"
                                />
                                {query && (
                                    <button
                                        type="button"
                                        onClick={() => setQuery('')}
                                        aria-label="Hapus pencarian"
                                        className="absolute right-2.5 top-1/2 flex h-6 w-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-md text-slate-400 transition-colors hover:bg-slate-200 hover:text-slate-700"
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>

                            <button
                                type="button"
                                onClick={toggleAllFiltered}
                                disabled={filtered.length === 0}
                                className="inline-flex h-11 cursor-pointer items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-sm font-semibold text-slate-600 transition-colors hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <CheckCheck className="h-4 w-4" />
                                {allFilteredSelected ? 'Batal pilih semua' : 'Pilih semua'}
                            </button>
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {tipeList.map((d) => {
                                const active = tipe === d;
                                const jumlah = d === 'all' ? machines.length : tipeCounts.get(d);
                                return (
                                    <button
                                        key={d}
                                        type="button"
                                        onClick={() => setTipe(d)}
                                        className={`inline-flex cursor-pointer items-center gap-2 rounded-full py-1.5 pl-3.5 pr-2 text-xs font-semibold transition-colors active:scale-95 ${
                                            active
                                                ? 'bg-gradient-to-r from-blue-600 to-indigo-600 text-white shadow-md shadow-blue-500/30'
                                                : 'border border-slate-200 bg-white text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700'
                                        }`}
                                    >
                                        {d === 'all' ? 'Semua tipe' : d}
                                        <span className={`rounded-full px-1.5 py-0.5 text-[10px] font-bold tabular-nums ${active ? 'bg-white/25 text-white' : 'bg-slate-100 text-slate-500'}`}>
                                            {jumlah}
                                        </span>
                                    </button>
                                );
                            })}
                        </div>
                    </section>

                    {/* ================= GRID ================= */}
                    {filtered.length === 0 ? (
                        <div className={`bc-pop flex flex-col items-center px-6 py-16 text-center ${card}`}>
                            <div className="mb-4 flex h-16 w-16 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                <SearchX className="h-8 w-8" />
                            </div>
                            <p className="text-base font-bold text-slate-800">Mesin tidak ditemukan</p>
                            <p className="mt-1 text-sm text-slate-500">Coba kata kunci lain atau ganti filter tipe alat.</p>
                            <button
                                type="button"
                                onClick={() => { setQuery(''); setTipe('all'); }}
                                className="mt-5 cursor-pointer rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-blue-500/30 transition-opacity hover:opacity-90 active:scale-95"
                            >
                                Reset filter
                            </button>
                        </div>
                    ) : (
                        <>
                            <div className="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
                                {visible.map((m) => (
                                    <MachineCard
                                        key={m.id}
                                        m={m}
                                        isSel={selected.has(m.id)}
                                        onToggle={toggleOne}
                                        onZoom={zoom}
                                        onCopy={copyCode}
                                    />
                                ))}
                            </div>

                            {filtered.length > limit && (
                                <div className="mt-6 flex flex-col items-center gap-1">
                                    <button
                                        type="button"
                                        onClick={() => setLimit((l) => l + PAGE_SIZE)}
                                        className="cursor-pointer rounded-xl border border-slate-200 bg-white px-5 py-2.5 text-sm font-semibold text-slate-600 transition-colors hover:bg-slate-50"
                                    >
                                        Tampilkan lebih banyak ({filtered.length - limit} lagi)
                                    </button>
                                    <p className="text-[11px] text-slate-400">
                                        Mesin yang belum tampil tetap ikut tercetak kalau terpilih.
                                    </p>
                                </div>
                            )}
                        </>
                    )}
                </main>

                {/* ================= AREA CETAK (hanya dirender saat print) ================= */}
                {printing && (
                    <div
                        className="hidden flex-wrap justify-center print:flex"
                        style={{ gap: `${GAP}mm`, padding: '4mm' }}
                    >
                        {toPrint.map((m) => (
                            <div
                                key={m.id}
                                style={{
                                    width: `${CARD_W}mm`,
                                    height: `${CARD_H}mm`,
                                    breakInside: 'avoid',
                                    pageBreakInside: 'avoid',
                                }}
                                className="flex flex-col items-center justify-between rounded-[4mm] border border-dashed border-slate-400 bg-white p-[2mm]"
                            >
                                {/* Nama Alat */}
                                <div
                                    className="w-full truncate text-center font-bold uppercase leading-none"
                                    style={{ fontSize: '6.5pt', color: NAVY }}
                                >
                                    {namaAlat(m)}
                                </div>

                                <div style={{ width: `${QR_MM}mm`, height: `${QR_MM}mm` }}>
                                    <QmosQr value={qrValueOf(m)} />
                                </div>

                                {/* Divisi · Asset + No. Mesin */}
                                <div className="w-full text-center leading-none">
                                    <div
                                        className="w-full truncate font-semibold"
                                        style={{ fontSize: '5.5pt', color: NAVY }}
                                    >
                                        {divisiOf(m)} · Asset {assetOf(m)}
                                        {tipeMesinOf(m) ? ` · ${tipeMesinOf(m)}` : ''}
                                    </div>
                                    <div
                                        className="mt-[0.8mm] w-full truncate font-mono font-bold"
                                        style={{ fontSize: '7pt', color: NAVY }}
                                    >
                                        {noKontrol(m)}
                                    </div>
                                </div>
                            </div>
                        ))}
                    </div>
                )}

                {/* ================= PREVIEW MODAL ================= */}
                {preview && (
                    <div
                        className="bc-fade fixed inset-0 z-50 flex items-end justify-center overflow-y-auto bg-slate-950/55 sm:items-center sm:p-4 print:hidden"
                        onClick={() => setPreview(null)}
                    >
                        <div
                            onClick={(e) => e.stopPropagation()}
                            className="bc-pop w-full max-w-sm overflow-hidden rounded-t-3xl border border-white/60 bg-white shadow-2xl sm:rounded-3xl"
                            role="dialog"
                            aria-modal="true"
                        >
                            <div className="relative overflow-hidden bg-gradient-to-br from-[#0b1d57] via-[#12328a] to-indigo-600 px-6 pb-16 pt-6 text-white">
                                <button
                                    type="button"
                                    onClick={() => setPreview(null)}
                                    className="absolute right-4 top-4 flex h-9 w-9 cursor-pointer items-center justify-center rounded-xl bg-white/15 transition-colors hover:bg-white/25 active:scale-90"
                                    aria-label="Tutup"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                                <p className="relative text-xs font-semibold text-blue-200">{namaAlat(preview)}</p>
                                <h3 className="relative mt-1 break-all pr-10 font-mono text-xl font-extrabold tracking-tight">{noKontrol(preview)}</h3>
                            </div>

                            <div className="-mt-11 px-6 pb-6">
                                <div ref={qrRef} className="relative mx-auto w-fit overflow-hidden rounded-2xl border border-slate-100 bg-white p-5 shadow-lg">
                                    <ScanFrame>
                                        <div className="p-1">
                                            <div className="h-[216px] w-[216px]">
                                                <QmosQr value={qrValueOf(preview)} />
                                            </div>
                                        </div>
                                    </ScanFrame>
                                </div>

                                {/* INFO MESIN */}
                                <div className="mt-4 divide-y divide-slate-100 rounded-xl border border-slate-100 bg-slate-50/70">
                                    <InfoRow label="Nama Alat" value={namaAlat(preview)} />
                                    {tipeMesinOf(preview) && <InfoRow label="Tipe" value={tipeMesinOf(preview)} mono />}
                                    <InfoRow label="Divisi" value={divisiOf(preview)} />
                                    <InfoRow label="No. Asset" value={assetOf(preview)} />
                                    <InfoRow label="No. Mesin" value={noKontrol(preview)} mono />
                                </div>

                                <p className="mt-2 break-all rounded-xl bg-slate-50 px-3 py-2 text-center font-mono text-[11px] text-slate-500">
                                    {qrValueOf(preview)}
                                </p>

                                <div className="mt-5 grid grid-cols-3 gap-2">
                                    <button
                                        type="button"
                                        onClick={() => copyCode(preview)}
                                        className="inline-flex cursor-pointer flex-col items-center gap-1 rounded-xl border border-slate-200 px-2 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 active:scale-95"
                                    >
                                        <Copy className="h-4 w-4" /> Salin
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => downloadSvg(preview)}
                                        className="inline-flex cursor-pointer flex-col items-center gap-1 rounded-xl border border-slate-200 px-2 py-2.5 text-xs font-semibold text-slate-700 transition-colors hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700 active:scale-95"
                                    >
                                        <Download className="h-4 w-4" /> Unduh
                                    </button>
                                    <button
                                        type="button"
                                        onClick={() => printOne(preview)}
                                        className="inline-flex cursor-pointer flex-col items-center gap-1 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-2 py-2.5 text-xs font-semibold text-white shadow-md shadow-blue-500/30 transition-opacity hover:opacity-90 active:scale-95"
                                    >
                                        <Printer className="h-4 w-4" /> Cetak
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                )}

                {/* ================= CONFIRM PRINT MODAL ================= */}
                {confirmOpen && (
                    <div
                        className="bc-fade fixed inset-0 z-50 flex items-end justify-center bg-slate-950/55 sm:items-center sm:p-4 print:hidden"
                        onClick={() => setConfirmOpen(false)}
                    >
                        <div
                            onClick={(e) => e.stopPropagation()}
                            className="bc-pop relative w-full max-w-sm overflow-hidden rounded-t-3xl border border-white/60 bg-white shadow-2xl sm:rounded-3xl"
                            role="alertdialog"
                            aria-modal="true"
                            aria-labelledby="bc-confirm-title"
                        >
                            <div className="absolute inset-x-0 top-0 h-1 bg-gradient-to-r from-blue-500 via-indigo-500 to-violet-500" />

                            <div className="px-7 pb-6 pt-9 text-center">
                                <div className="bc-icon mx-auto flex h-16 w-16 items-center justify-center rounded-2xl bg-blue-50 text-blue-600 ring-8 ring-blue-100">
                                    <Printer className="h-8 w-8" />
                                </div>
                                <h3 id="bc-confirm-title" className="mt-5 text-lg font-bold tracking-tight text-slate-900">
                                    Cetak QR mesin?
                                </h3>
                                <p className="mt-2 text-sm leading-6 text-slate-500">
                                    <b className="text-slate-800">{selectedCount} label QR mesin</b> akan dicetak. Di dialog print pilih
                                    ukuran A4, Scale 100%, atau &quot;Save as PDF&quot; untuk 1 file.
                                </p>
                            </div>

                            <div className="grid grid-cols-2 gap-3 border-t border-slate-100 bg-slate-50/80 px-6 py-4">
                                <button
                                    type="button"
                                    onClick={() => setConfirmOpen(false)}
                                    className="cursor-pointer rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-semibold text-slate-600 transition-colors hover:bg-slate-100 active:scale-[.98]"
                                >
                                    Batal
                                </button>
                                <button
                                    type="button"
                                    onClick={doPrint}
                                    className="cursor-pointer rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-3 text-sm font-semibold text-white shadow-md shadow-blue-500/30 transition-opacity hover:opacity-90 active:scale-[.98]"
                                >
                                    Ya, cetak
                                </button>
                            </div>
                        </div>
                    </div>
                )}

                {/* ================= TOAST ================= */}
                {toast && (
                    <div
                        key={toast.id}
                        className="bc-toast fixed bottom-6 left-1/2 z-[60] w-[calc(100%-2rem)] max-w-sm overflow-hidden rounded-2xl bg-slate-900 text-white shadow-xl print:hidden"
                        role="status"
                        aria-live="polite"
                    >
                        <div className="flex items-center gap-3 px-4 py-3">
                            <span className={`flex h-7 w-7 shrink-0 items-center justify-center rounded-full ${toast.type === 'error' ? 'bg-rose-500' : 'bg-emerald-500'}`}>
                                {toast.type === 'error' ? <X className="h-4 w-4" strokeWidth={3} /> : <Check className="h-4 w-4" strokeWidth={3} />}
                            </span>
                            <p className="text-sm font-semibold">{toast.message}</p>
                        </div>
                        <div className={`bc-bar h-0.5 ${toast.type === 'error' ? 'bg-rose-400' : 'bg-emerald-400'}`} />
                    </div>
                )}
            </div>
        </>
    );
}