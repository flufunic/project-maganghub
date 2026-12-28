import Sidebar from '@/Components/Sidebar';
import HamburgerBadge from '@/Components/HamburgerBadge';
import MachineDetailModal from '@/Components/MachineDetailModal';
import PageBackground from '@/Components/PageBackground';
import { PrintLabels } from '@/Components/QrLabel';
import React, { memo, useCallback, useEffect, useState } from 'react';
import axios from 'axios';
import { Head, Link, router, usePage } from '@inertiajs/react';

/* ------------------------------------------------------------------
| ICON
------------------------------------------------------------------ */
const ICONS = {
    eye: {
        paths: [
            'M2.036 12.322a1.012 1.012 0 010-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178z',
            'M15 12a3 3 0 11-6 0 3 3 0 016 0z',
        ],
    },
    menu: { sw: 2, paths: ['M4 6h16M4 12h16M4 18h16'] },
    close: { sw: 2, paths: ['M6 6l12 12M18 6L6 18'] },
    check: { sw: 2.6, paths: ['M5 12.5l4.5 4.5L19 7.5'] },
    download: { sw: 2, paths: ['M12 3v12m0 0 4-4m-4 4-4-4', 'M5 21h14'] },
    sync: { sw: 2, paths: ['M20 11a8 8 0 10-2.3 5.7', 'M20 4v7h-7'] },
    print: {
        paths: [
            'M6 9V3.75h12V9M6 18H4.5A1.5 1.5 0 013 16.5v-6A1.5 1.5 0 014.5 9h15a1.5 1.5 0 011.5 1.5v6a1.5 1.5 0 01-1.5 1.5H18',
            'M6 14h12v6.75H6z',
        ],
    },
    alert: {
        paths: [
            'M12 9v4',
            'M12 17h.01',
            'M10.3 4.5L2.8 17a2 2 0 001.7 3h15a2 2 0 001.7-3L13.7 4.5a2 2 0 00-3.4 0z',
        ],
    },
    search: { sw: 2, paths: ['M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z'] },
    box: {
        paths: ['M21 7.5l-9-4.5-9 4.5m18 0l-9 4.5m9-4.5v9l-9 4.5m0-9L3 7.5m9 4.5v9M3 7.5v9l9 4.5'],
    },
    layers: { paths: ['M12 3l9 5-9 5-9-5 9-5z', 'M3 13l9 5 9-5'] },
    power: { sw: 2, paths: ['M12 3v9', 'M6.3 7.3a8 8 0 1011.4 0'] },
};

const Icon = memo(function Icon({ type, className = 'h-4 w-4' }) {
    const icon = ICONS[type];
    if (!icon) return null;

    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={icon.sw ?? 1.8}
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            {icon.paths.map((d, i) => (
                <path key={i} d={d} />
            ))}
        </svg>
    );
});

/* ------------------------------------------------------------------
| STYLE TOKENS
------------------------------------------------------------------ */
const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-sm';

const selectClass =
    'h-9 w-full cursor-pointer rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 outline-none transition-colors hover:border-slate-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10';

const inputClass =
    'h-9 w-full rounded-lg border border-slate-200 bg-slate-50 pl-9 pr-3 text-xs text-slate-700 outline-none transition-colors placeholder:text-slate-400 hover:border-slate-300 focus:border-blue-500 focus:bg-white focus:ring-4 focus:ring-blue-500/10';

const iconBtn =
    'inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg transition-colors duration-150';

const td = 'border-b border-r border-slate-100 px-3 py-2.5';

function Field({ label, children }) {
    return (
        <label className="flex min-w-0 flex-col gap-1">
            <span className="text-[11px] font-medium text-slate-400">{label}</span>
            {children}
        </label>
    );
}

function Filter({ label, value, options = [], onChange }) {
    return (
        <Field label={label}>
            <select value={value || ''} onChange={(e) => onChange(e.target.value)} className={selectClass}>
                <option value="">Semua</option>
                {options.map((o) =>
                    typeof o === 'string' ? (
                        <option key={o} value={o}>{o}</option>
                    ) : (
                        <option key={o.value} value={o.value}>{o.label}</option>
                    )
                )}
            </select>
        </Field>
    );
}

/* Toast (success / warning / error) */
function Toast({ tone = 'emerald', title, message, onClose, icon }) {
    const tones = {
        emerald: { bar: 'from-emerald-400 to-green-600', ico: 'bg-emerald-50 text-emerald-600' },
        amber: { bar: 'from-amber-400 to-orange-500', ico: 'bg-amber-50 text-amber-600' },
        red: { bar: 'from-rose-400 to-red-600', ico: 'bg-red-50 text-red-600' },
    };
    const t = tones[tone];

    return (
        <div className="idx-slide fixed right-5 top-5 z-[140] flex w-[360px] max-w-[calc(100vw-2.5rem)] items-start gap-3 overflow-hidden rounded-2xl border border-slate-200 bg-white p-4 shadow-xl">
            <div className={`absolute left-0 top-0 h-full w-1 bg-gradient-to-b ${t.bar}`} />

            <div className={`flex h-10 w-10 shrink-0 items-center justify-center rounded-xl ${t.ico}`}>
                <Icon type={icon} className="h-5 w-5" />
            </div>

            <div className="min-w-0 flex-1">
                <p className="text-sm font-bold text-slate-800">{title}</p>
                <p className="mt-0.5 text-sm leading-relaxed text-slate-500">{message}</p>
            </div>

            <button
                type="button"
                onClick={onClose}
                aria-label="Tutup"
                className="flex h-7 w-7 cursor-pointer items-center justify-center rounded-lg text-slate-300 transition-colors hover:bg-slate-100 hover:text-slate-500"
            >
                <Icon type="close" className="h-4 w-4" />
            </button>

            <span className="idx-progress absolute bottom-0 left-0 h-0.5 w-full origin-left bg-slate-200" />
        </div>
    );
}

/* Modal: set zona unit terpilih / semua hasil filter / satu divisi */
function ZonaModal({ selectedIds, totalFiltered, filters, zonaOptions, divisiOptions = [], divisiCounts = {}, onClose, onDone }) {
    const [zona, setZona] = useState(''); // '' = belum memilih, '-' = kosongkan zona
    const [divisi, setDivisi] = useState('');
    const [scope, setScope] = useState(selectedIds.length > 0 ? 'terpilih' : 'filter');
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const onKey = (e) => e.key === 'Escape' && !busy && onClose();
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [busy, onClose]);

    const jumlah =
        scope === 'terpilih' ? selectedIds.length
        : scope === 'filter' ? totalFiltered
        : (divisiCounts[divisi] ?? 0);

    const siap = zona !== '' && jumlah > 0 && (scope !== 'divisi' || divisi !== '');
    const zonaKirim = zona === '-' ? '' : zona;

    const simpan = () => {
        setBusy(true);

        const payload =
            scope === 'terpilih' ? { ids: selectedIds, zona: zonaKirim }
            : scope === 'divisi' ? { divisi, zona: zonaKirim }
            : { semua_hasil: true, filter: filters, zona: zonaKirim };

        router.post('/machines/zona', payload, {
            preserveScroll: true,
            onSuccess: () => {
                onDone();
                onClose();
            },
            onFinish: () => setBusy(false),
        });
    };

    const opsi = [
        { key: 'terpilih', label: `Unit yang dicentang (${selectedIds.length})`, off: selectedIds.length === 0 },
        { key: 'filter', label: `Semua unit hasil filter (${totalFiltered})`, off: totalFiltered === 0 },
        { key: 'divisi', label: 'Semua unit dalam satu divisi', off: divisiOptions.length === 0 },
    ];

    return (
        <div
            onClick={() => !busy && onClose()}
            className="idx-fade fixed inset-0 z-[130] flex items-center justify-center bg-slate-950/50 px-4"
        >
            <div onClick={(e) => e.stopPropagation()} className="idx-pop w-full max-w-sm rounded-2xl bg-white p-5 shadow-2xl">
                <h3 className="text-base font-bold text-slate-900">Set zona unit</h3>
                <p className="mt-1 text-xs leading-relaxed text-slate-500">
                    Pilih unit mana yang diubah, lalu pilih zonanya.
                </p>

                <div className="mt-4 space-y-2">
                    {opsi.map((o) => (
                        <label
                            key={o.key}
                            className={`flex items-center gap-2.5 rounded-xl border px-3 py-2.5 text-xs font-semibold transition-colors ${
                                o.off
                                    ? 'cursor-not-allowed border-slate-100 bg-slate-50 text-slate-300'
                                    : scope === o.key
                                    ? 'cursor-pointer border-blue-300 bg-blue-50 text-blue-700'
                                    : 'cursor-pointer border-slate-200 text-slate-600 hover:border-slate-300'
                            }`}
                        >
                            <input
                                type="radio"
                                name="scope"
                                disabled={o.off}
                                checked={scope === o.key}
                                onChange={() => setScope(o.key)}
                                className="h-4 w-4 text-blue-600"
                            />
                            {o.label}
                        </label>
                    ))}

                    {scope === 'divisi' && (
                        <select value={divisi} onChange={(e) => setDivisi(e.target.value)} className={selectClass}>
                            <option value="">Pilih divisi…</option>
                            {divisiOptions.map((d) => (
                                <option key={d} value={d}>
                                    {d} ({divisiCounts[d] ?? 0} unit)
                                </option>
                            ))}
                        </select>
                    )}
                </div>

                <select value={zona} onChange={(e) => setZona(e.target.value)} className={`${selectClass} mt-4`}>
                    <option value="" disabled>Pilih zona…</option>
                    <option value="-">Kosongkan zona</option>
                    {zonaOptions.map((z) => (
                        <option key={z.kode} value={z.kode}>{z.label}</option>
                    ))}
                </select>

                <div className="mt-5 flex gap-2">
                    <button
                        type="button"
                        onClick={onClose}
                        disabled={busy}
                        className="flex-1 cursor-pointer rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 hover:bg-slate-50"
                    >
                        Batal
                    </button>
                    <button
                        type="button"
                        onClick={simpan}
                        disabled={busy || !siap}
                        className="flex-1 cursor-pointer rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-60"
                    >
                        {busy ? 'Menyimpan...' : `Simpan (${jumlah})`}
                    </button>
                </div>
            </div>
        </div>
    );
}

/* Satu baris tabel. Di-memo: centang satu baris tidak merender ulang baris lain. */
const Row = memo(function Row({ u, no, on, onToggle, onDetail, onPrint }) {
    return (
        <tr className={`transition-colors duration-150 hover:bg-blue-50/50 ${on ? 'bg-blue-50/60' : 'even:bg-slate-50/50'}`}>
            <td className={`${td} text-center`}>
                <input
                    type="checkbox"
                    checked={on}
                    onChange={() => onToggle(u.id)}
                    aria-label={`Pilih ${u.no_kontrol}`}
                    className="h-4 w-4 cursor-pointer rounded border-slate-300 text-blue-600 focus:ring-blue-400"
                />
            </td>
            <td className={`${td} bg-slate-50/80 text-center font-semibold text-slate-500`}>{no}</td>
            <td className={`${td} whitespace-nowrap`}>
                <button
                    type="button"
                    onClick={() => onDetail(u)}
                    className="cursor-pointer font-mono text-xs font-bold text-blue-600 hover:underline"
                >
                    {u.no_kontrol}
                </button>
            </td>
            <td className={`${td} whitespace-nowrap font-semibold text-slate-800`}>{u.nama_mesin ?? '-'}</td>
            <td className={`${td} whitespace-nowrap text-center font-mono text-xs text-slate-600`}>{u.tipe_mesin ?? '-'}</td>
            <td className={`${td} text-center font-medium text-slate-600`}>{u.no_asset ?? '-'}</td>
            <td className={`${td} text-center`}>
                <span className="inline-flex min-w-[28px] items-center justify-center rounded-full bg-blue-50 px-2 py-0.5 text-xs font-bold text-blue-600">
                    {u.urutan ?? '-'}
                </span>
            </td>
            <td className={`${td} text-center text-slate-600`}>{u.plant ?? '-'}</td>
            <td className={`${td} whitespace-nowrap text-slate-600`}>{u.divisi ?? '-'}</td>
            <td className={`${td} text-center`}>
                {u.kategori ? (
                    <span className="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                        {u.kategori}
                    </span>
                ) : (
                    '-'
                )}
            </td>
            <td className={`${td} text-center`}>
                <span
                    className={`rounded-md px-1.5 py-0.5 text-[10px] font-bold ${
                        u.zona ? 'bg-violet-50 text-violet-600' : 'bg-amber-50 text-amber-600'
                    }`}
                >
                    {u.zona ? u.zona : 'Belum'}
                </span>
            </td>
            <td className={`${td} text-center`}>
                <span
                    className={`rounded-full px-2.5 py-0.5 text-[10px] font-bold ${
                        u.is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-600'
                    }`}
                >
                    {u.is_active ? 'Aktif' : 'Nonaktif'}
                </span>
            </td>
            <td className="border-b border-slate-100 px-3 py-2.5">
                <div className="flex items-center justify-center gap-1.5">
                    <button
                        type="button"
                        title="Lihat detail & QR"
                        aria-label="Lihat detail dan QR"
                        onClick={() => onDetail(u)}
                        className={`${iconBtn} bg-blue-50 text-blue-600 hover:bg-blue-600 hover:text-white`}
                    >
                        <Icon type="eye" />
                    </button>
                    <button
                        type="button"
                        title="Cetak label QR"
                        aria-label="Cetak label QR"
                        onClick={() => onPrint(u)}
                        className={`${iconBtn} bg-slate-100 text-slate-600 hover:bg-slate-700 hover:text-white`}
                    >
                        <Icon type="print" />
                    </button>
                </div>
            </td>
        </tr>
    );
});

const HEADERS = [
    'No', 'Nomor Mesin', 'Nama Mesin', 'Tipe', 'No. Aset', 'Urutan Aset',
    'Plant', 'Divisi', 'Kategori', 'Zona', 'Status', 'Aksi',
];

const STATUS_OPTIONS = [
    { value: 'aktif', label: 'Aktif' },
    { value: 'nonaktif', label: 'Nonaktif' },
];

/* Partial reload: hanya minta data yang berubah saat filter / ganti halaman.
   options, zonaOptions, divisiCounts tidak ikut dihitung ulang di server. */
const ONLY_LIST = ['units', 'stats', 'filters'];

const firstError = (errs) => Object.values(errs || {})[0] || 'Terjadi kesalahan.';

export default function Index({ units, filters = {}, stats = {}, options, zonaOptions = [], divisiCounts = {} }) {
    const { flash, auth } = usePage().props;
    const isAdmin = ['admin', 'pimpinan'].includes(auth?.user?.role);

    const [showSidebar, setShowSidebar] = useState(false);
    const [f, setF] = useState(filters);
    const [search, setSearch] = useState(filters.search || '');
    const [hasil, setHasil] = useState(true);

    // sinkron QMOS
    const [syncing, setSyncing] = useState(false);
    const [errorMessage, setErrorMessage] = useState('');

    // pilihan baris (tetap ada walau pindah halaman)
    const [selected, setSelected] = useState(() => new Set());

    // modal
    const [detail, setDetail] = useState(null);
    const [zonaOpen, setZonaOpen] = useState(false);

    // cetak label (langsung di halaman ini, tanpa tab baru)
    const [printItems, setPrintItems] = useState([]);
    const [preparing, setPreparing] = useState(false);

    // toast
    const [showSuccess, setShowSuccess] = useState(false);
    const [successMessage, setSuccessMessage] = useState('');

    useEffect(() => {
        if (flash?.success) {
            setSuccessMessage(flash.success);
            setShowSuccess(true);
        }
    }, [flash]);

    useEffect(() => {
        if (!showSuccess) return;
        const timer = setTimeout(() => setShowSuccess(false), 4000);
        return () => clearTimeout(timer);
    }, [showSuccess]);

    useEffect(() => {
        if (!errorMessage) return;
        const timer = setTimeout(() => setErrorMessage(''), 7000);
        return () => clearTimeout(timer);
    }, [errorMessage]);

    /* ---------------- FILTER ---------------- */
    const apply = (patch) => {
        const next = { ...f, ...patch };
        Object.keys(next).forEach((k) => !next[k] && delete next[k]);
        setF(next);

        router.get('/machines', next, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ONLY_LIST,
        });
    };

    const resetFilter = () => {
        setF({});
        setSearch('');
        router.get('/machines', {}, { preserveState: true, replace: true, only: ONLY_LIST });
    };

    /* ---------------- SINKRON QMOS ---------------- */
    const sinkron = () => {
        setHasil(true);
        setErrorMessage('');

        router.post(
            '/machines/qmos-sync',
            {},
            {
                preserveScroll: true,
                onStart: () => setSyncing(true),
                onError: (errs) => setErrorMessage(firstError(errs)),
                onFinish: () => setSyncing(false),
            }
        );
    };

    /* ---------------- PILIH BARIS ---------------- */
    const pageIds = units.data.map((u) => u.id);
    const allPageSelected = pageIds.length > 0 && pageIds.every((id) => selected.has(id));

    const toggleOne = useCallback((id) => {
        setSelected((s) => {
            const n = new Set(s);
            n.has(id) ? n.delete(id) : n.add(id);
            return n;
        });
    }, []);

    const togglePage = () =>
        setSelected((s) => {
            const n = new Set(s);
            pageIds.forEach((id) => (allPageSelected ? n.delete(id) : n.add(id)));
            return n;
        });

    /* ---------------- CETAK ---------------- */
    // satu unit: datanya sudah ada di baris
    const cetakSatu = useCallback((u) => setPrintItems([u]), []);
    const bukaDetail = useCallback((u) => setDetail(u), []);

    // banyak unit (bisa lintas halaman): ambil datanya dulu dari server
    const cetakTerpilih = async () => {
        if (selected.size === 0) return;

        setPreparing(true);
        try {
            const { data } = await axios.post(
                '/machines/labels',
                { ids: [...selected] },
                { headers: { Accept: 'application/json' } }
            );
            setPrintItems(data);
        } catch (err) {
            setErrorMessage(err.response?.data?.message || 'Gagal menyiapkan label QR.');
        } finally {
            setPreparing(false);
        }
    };

    const refresh = () => router.reload({ only: ['units', 'stats'], preserveScroll: true });

    const result = flash?.import_result;
    const adaFilter = Object.keys(f).length > 0;
    const nomorAwal = units.from ?? 1;
    const queryString = new URLSearchParams(f).toString();

    const cards = [
        {
            label: 'Total unit mesin',
            value: units.total,
            hint: adaFilter ? 'Sesuai filter aktif' : 'Seluruh inventaris (data QMOS)',
            icon: 'box',
            tone: 'from-blue-500 to-indigo-600',
            soft: 'bg-blue-50 text-blue-600',
        },
        {
            label: 'Jumlah No. Aset',
            value: stats.jenis ?? 0,
            hint: 'Kelompok aset berbeda',
            icon: 'layers',
            tone: 'from-violet-500 to-purple-600',
            soft: 'bg-violet-50 text-violet-600',
        },
        {
            label: 'Belum ada zona',
            value: stats.tanpa_zona ?? 0,
            hint: 'Perlu diatur zonanya',
            icon: 'alert',
            tone: 'from-amber-400 to-orange-500',
            soft: 'bg-amber-50 text-amber-600',
        },
        {
            label: 'Unit nonaktif',
            value: stats.nonaktif ?? 0,
            hint: 'Status dari QMOS',
            icon: 'power',
            tone: 'from-rose-400 to-red-600',
            soft: 'bg-red-50 text-red-600',
        },
    ];

    return (
        <>
            <Sidebar open={showSidebar} onClose={() => setShowSidebar(false)} />
            <Head title="Daftar Mesin" />

            {/* Dialog print langsung (tanpa tab baru) */}
            <PrintLabels items={printItems} onDone={() => setPrintItems([])} />

            <style>{`
                @keyframes idxFade { from { opacity: 0; } to { opacity: 1; } }
                @keyframes idxPop { from { opacity: 0; transform: translateY(10px) scale(.97); } to { opacity: 1; transform: translateY(0) scale(1); } }
                @keyframes idxSlide { from { opacity: 0; transform: translateX(24px); } to { opacity: 1; transform: translateX(0); } }
                @keyframes idxSpin { to { transform: rotate(360deg); } }
                @keyframes idxProgress { from { transform: scaleX(1); } to { transform: scaleX(0); } }

                .idx-fade { animation: idxFade .2s ease-out both; }
                .idx-pop { animation: idxPop .25s cubic-bezier(.22,1,.36,1) both; }
                .idx-slide { animation: idxSlide .3s cubic-bezier(.22,1,.36,1) both; }
                .idx-spin { animation: idxSpin .8s linear infinite; }
                .idx-progress { animation: idxProgress 4s linear forwards; }

                .idx-scroll::-webkit-scrollbar { width: 8px; height: 8px; }
                .idx-scroll::-webkit-scrollbar-track { background: transparent; }
                .idx-scroll::-webkit-scrollbar-thumb { background: rgba(100,116,139,.35); border-radius: 999px; }
                .idx-scroll::-webkit-scrollbar-thumb:hover { background: rgba(100,116,139,.55); }

                @media (prefers-reduced-motion: reduce) {
                    .idx-fade, .idx-pop, .idx-slide, .idx-progress { animation: none !important; }
                }
            `}</style>

            <div className="relative flex min-h-screen w-full flex-col overflow-x-hidden bg-slate-50 text-slate-800">
                <PageBackground />

                {/* HEADER */}
                <header className="sticky top-0 z-40 bg-gradient-to-r from-[#061033] via-[#0b1d57] to-[#12328a] shadow-md">
                    <div className="w-full px-3 py-3 sm:px-5 2xl:px-8">
                        <div className="flex items-center gap-3">
                            <button
                                type="button"
                                onClick={() => setShowSidebar(true)}
                                className="relative flex h-10 w-10 shrink-0 cursor-pointer items-center justify-center rounded-xl border border-white/15 bg-white/10 text-white transition-colors hover:bg-white/20 active:scale-95"
                                title="Menu"
                                aria-label="Buka menu"
                            >
                                <Icon type="menu" className="h-5 w-5" />
                                <HamburgerBadge open={showSidebar} />
                            </button>

                            <div className="min-w-0">
                                <h1 className="truncate text-base font-semibold tracking-tight text-white sm:text-lg">
                                    Daftar Mesin
                                </h1>
                                <p className="truncate text-xs text-blue-200/80">
                                    Data mesin dari QMOS, zona & QR code
                                </p>
                            </div>
                        </div>
                    </div>

                    <div className="h-[3px] bg-gradient-to-r from-blue-400 via-violet-400 via-cyan-300 to-blue-400" />
                </header>

                {/* MAIN */}
                <main className="w-full flex-1 px-3 py-4 sm:px-5 2xl:px-8">
                    {/* STAT CARDS */}
                    <div className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        {cards.map((item) => (
                            <div key={item.label} className={`relative overflow-hidden p-4 ${card}`}>
                                <div className={`absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r ${item.tone}`} />

                                <div className="flex items-center justify-between gap-3">
                                    <div className="min-w-0">
                                        <p className="text-xs font-medium text-slate-500">{item.label}</p>
                                        <p className="mt-1.5 truncate text-2xl font-bold tracking-tight text-slate-900">
                                            {item.value}
                                        </p>
                                        <p className="mt-0.5 truncate text-[11px] text-slate-400">{item.hint}</p>
                                    </div>

                                    <span className={`flex h-11 w-11 shrink-0 items-center justify-center rounded-xl ${item.soft}`}>
                                        <Icon type={item.icon} className="h-5 w-5" />
                                    </span>
                                </div>
                            </div>
                        ))}
                    </div>

                    {/* TOOLBAR */}
                    <div className={`mb-4 ${card}`}>
                        <div className="flex flex-col gap-4 px-5 py-4 lg:flex-row lg:items-center lg:justify-between">
                            <div className="min-w-0">
                                <div className="flex flex-wrap items-center gap-2">
                                    <h2 className="text-lg font-bold tracking-tight text-slate-900">Daftar Mesin</h2>
                                    <span className="rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-600">
                                        {units.total} unit
                                    </span>
                                    {adaFilter && (
                                        <span className="rounded-full bg-violet-50 px-2.5 py-0.5 text-[11px] font-semibold text-violet-600">
                                            Filter aktif
                                        </span>
                                    )}
                                    {selected.size > 0 && (
                                        <span className="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-600">
                                            {selected.size} dipilih
                                        </span>
                                    )}
                                </div>
                                <p className="mt-1 text-[11px] text-slate-400">
                                    1 baris = 1 unit mesin, urut No. Aset lalu Urutan Aset (sama seperti QMOS).
                                </p>
                            </div>

                            <div className="flex flex-wrap items-center gap-2.5">
                                {selected.size > 0 && (
                                    <>
                                        <button
                                            type="button"
                                            onClick={cetakTerpilih}
                                            disabled={preparing}
                                            className="inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-blue-200 bg-blue-50 px-3.5 text-xs font-semibold text-blue-700 transition-colors hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-60"
                                        >
                                            {preparing ? (
                                                <span className="idx-spin h-4 w-4 rounded-full border-2 border-blue-200 border-t-blue-600" />
                                            ) : (
                                                <Icon type="print" className="h-4 w-4" />
                                            )}
                                            {preparing ? 'Menyiapkan…' : `Cetak QR terpilih (${selected.size})`}
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => setSelected(new Set())}
                                            className="inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-500 transition-colors hover:bg-slate-50"
                                        >
                                            <Icon type="close" className="h-3.5 w-3.5" />
                                            Batal pilih
                                        </button>
                                    </>
                                )}

                                {isAdmin && (
                                    <button
                                        type="button"
                                        onClick={() => setZonaOpen(true)}
                                        className="inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-violet-200 bg-violet-50 px-3.5 text-xs font-semibold text-violet-700 transition-colors hover:bg-violet-100"
                                    >
                                        <Icon type="layers" className="h-4 w-4" />
                                        Set Zona
                                    </button>
                                )}

                                <a
                                    href={`/machines/export${queryString ? `?${queryString}` : ''}`}
                                    className="inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 text-xs font-semibold text-emerald-700 transition-colors hover:bg-emerald-100"
                                >
                                    <Icon type="download" className="h-4 w-4" />
                                    Export Excel{adaFilter ? ' (filter)' : ''}
                                </a>

                                <Link
                                    href={`/machines/print-all?${queryString}`}
                                    className="inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-slate-200 bg-white px-3.5 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50"
                                >
                                    <Icon type="print" className="h-4 w-4" />
                                    Print Semua QR{adaFilter ? ' (filter)' : ''}
                                </Link>

                                {isAdmin && (
                                    <button
                                        type="button"
                                        onClick={sinkron}
                                        disabled={syncing}
                                        title="Tarik data terbaru dari API QMOS"
                                        className="inline-flex h-9 cursor-pointer items-center justify-center gap-1.5 rounded-lg bg-gradient-to-r from-blue-600 to-indigo-600 px-3.5 text-xs font-semibold text-white shadow-md shadow-blue-500/30 transition-opacity hover:opacity-90 disabled:cursor-not-allowed disabled:opacity-60"
                                    >
                                        {syncing ? (
                                            <span className="idx-spin h-4 w-4 rounded-full border-2 border-white/40 border-t-white" />
                                        ) : (
                                            <Icon type="sync" className="h-4 w-4" />
                                        )}
                                        {syncing ? 'Menyinkron…' : 'Sinkron QMOS'}
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* HASIL SINKRON */}
                    {result && hasil && (
                        <div className={`idx-pop relative mb-4 overflow-hidden p-4 ${card}`}>
                            <div className="absolute left-0 top-0 h-full w-1 bg-gradient-to-b from-emerald-400 to-green-600" />
                            <div className="flex items-start gap-3 pl-2">
                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600">
                                    <Icon type="check" className="h-5 w-5" />
                                </span>

                                <div className="min-w-0 flex-1">
                                    <p className="text-sm font-bold text-slate-800">Sinkronisasi QMOS selesai</p>
                                    <p className="mt-0.5 text-sm text-slate-500">
                                        {result.rows} baris dibaca · {result.types_new} jenis baru · {result.units_new} unit baru ·{' '}
                                        {result.units_updated} unit diperbarui
                                        {result.units_restored > 0 && ` · ${result.units_restored} unit dipulihkan`}
                                        {result.pruned > 0 && ` · ${result.pruned} unit dihapus (sudah tidak ada di QMOS)`}
                                        .
                                    </p>

                                    {/* UNIT YANG DIHAPUS KARENA SUDAH TIDAK ADA DI QMOS */}
                                    {result.pruned_rows?.length > 0 && (
                                        <div className="mt-3 overflow-hidden rounded-xl border border-red-200 bg-red-50/60">
                                            <p className="px-3.5 py-2.5 text-xs font-semibold text-red-700">
                                                {result.pruned_rows.length} unit dihapus karena sudah tidak ada di QMOS
                                            </p>
                                            <div className="idx-scroll max-h-48 overflow-auto border-t border-red-200/70 bg-white">
                                                <table className="w-full border-separate border-spacing-0 text-[11px]">
                                                    <tbody>
                                                        {result.pruned_rows.map((x, i) => (
                                                            <tr key={i} className="even:bg-slate-50/60">
                                                                <td className="whitespace-nowrap px-3 py-1.5 font-mono font-bold text-slate-600">{x.no_mesin}</td>
                                                                <td className="px-3 py-1.5 text-slate-600">{x.nama ?? '-'}</td>
                                                                <td className="px-3 py-1.5 text-slate-400">Aset {x.no_asset ?? '-'}</td>
                                                            </tr>
                                                        ))}
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    )}

                                    {/* peringatan (mis. penghapusan dibatalkan karena melewati batas aman) */}
                                    {result.warnings?.length > 0 && (
                                        <ul className="mt-2 list-disc space-y-0.5 rounded-xl bg-amber-50 py-2 pl-7 pr-3 text-xs text-amber-700">
                                            {result.warnings.map((w, i) => (
                                                <li key={i}>{w}</li>
                                            ))}
                                        </ul>
                                    )}
                                </div>

                                <button
                                    type="button"
                                    onClick={() => setHasil(false)}
                                    aria-label="Tutup"
                                    className="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-600"
                                >
                                    <Icon type="close" className="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                    )}

                    {/* FILTER */}
                    <div className={`mb-4 p-4 ${card}`}>
                        <div className="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                            <Filter label="Divisi" value={f.divisi} options={options?.divisi}
                                onChange={(v) => apply({ divisi: v })} />

                            <Filter label="Kategori" value={f.kategori} options={options?.kategori}
                                onChange={(v) => apply({ kategori: v })} />

                            <Field label="Zona">
                                <select
                                    value={f.zona || ''}
                                    onChange={(e) => apply({ zona: e.target.value })}
                                    className={selectClass}
                                >
                                    <option value="">Semua</option>
                                    <option value="-">Belum ada zona</option>
                                    {zonaOptions.map((z) => (
                                        <option key={z.kode} value={z.kode}>{z.label}</option>
                                    ))}
                                </select>
                            </Field>

                            <Filter label="Status" value={f.status} options={STATUS_OPTIONS}
                                onChange={(v) => apply({ status: v })} />

                            <div className="col-span-2 md:col-span-1">
                                <Field label="Cari mesin">
                                    <div className="relative">
                                        <span className="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400">
                                            <Icon type="search" className="h-4 w-4" />
                                        </span>
                                        <input
                                            type="text"
                                            value={search}
                                            onChange={(e) => setSearch(e.target.value)}
                                            onKeyDown={(e) => e.key === 'Enter' && apply({ search })}
                                            placeholder="Nomor, nama, aset, merek… Enter"
                                            className={inputClass}
                                        />
                                    </div>
                                </Field>
                            </div>

                            <div className="flex items-end">
                                {adaFilter && (
                                    <button
                                        type="button"
                                        onClick={resetFilter}
                                        className="inline-flex h-9 w-full cursor-pointer items-center justify-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-3 text-xs font-semibold text-red-600 transition-colors hover:bg-red-100"
                                    >
                                        <Icon type="close" className="h-3.5 w-3.5" />
                                        Reset Filter
                                    </button>
                                )}
                            </div>
                        </div>
                    </div>

                    {/* TABEL */}
                    <div className={`overflow-hidden ${card}`}>
                        <div className="idx-scroll w-full overflow-x-auto">
                            <table className="w-full border-separate border-spacing-0 text-[13px]">
                                <thead className="text-white">
                                    <tr className="bg-[#0b1a4d]">
                                        <th className="w-10 border-b border-r border-white/10 bg-[#0b1a4d] px-3 py-3">
                                            <input
                                                type="checkbox"
                                                checked={allPageSelected}
                                                onChange={togglePage}
                                                aria-label="Pilih semua di halaman ini"
                                                className="h-4 w-4 cursor-pointer rounded border-white/40 text-blue-600"
                                            />
                                        </th>
                                        {HEADERS.map((h) => (
                                            <th
                                                key={h}
                                                className="whitespace-nowrap border-b border-r border-white/10 bg-[#0b1a4d] px-3 py-3 text-center text-[11px] font-semibold tracking-wide last:border-r-0"
                                            >
                                                {h}
                                            </th>
                                        ))}
                                    </tr>
                                </thead>

                                <tbody>
                                    {units.data.length === 0 ? (
                                        <tr>
                                            <td colSpan={HEADERS.length + 1} className="px-6 py-16 text-center">
                                                <div className="flex flex-col items-center">
                                                    <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100">
                                                        <Icon type="box" className="h-7 w-7 text-slate-400" />
                                                    </div>
                                                    <p className="font-semibold text-slate-700">Tidak ada data</p>
                                                    <p className="mt-1 text-sm text-slate-400">
                                                        {adaFilter
                                                            ? 'Tidak ada mesin yang cocok dengan filter. Coba reset filter.'
                                                            : isAdmin
                                                            ? 'Klik Sinkron QMOS untuk mengisi data mesin.'
                                                            : 'Belum ada data mesin.'}
                                                    </p>
                                                </div>
                                            </td>
                                        </tr>
                                    ) : (
                                        units.data.map((u, i) => (
                                            <Row
                                                key={u.id}
                                                u={u}
                                                no={nomorAwal + i}
                                                on={selected.has(u.id)}
                                                onToggle={toggleOne}
                                                onDetail={bukaDetail}
                                                onPrint={cetakSatu}
                                            />
                                        ))
                                    )}
                                </tbody>
                            </table>
                        </div>

                        {/* PAGINATION */}
                        {units.last_page > 1 && (
                            <div className="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 bg-slate-50/60 px-5 py-3">
                                <p className="text-sm text-slate-500">
                                    Menampilkan{' '}
                                    <span className="font-semibold text-slate-700">{units.from}</span> -{' '}
                                    <span className="font-semibold text-slate-700">{units.to}</span> dari{' '}
                                    <span className="font-semibold text-slate-700">{units.total}</span> unit
                                </p>

                                <div className="flex flex-wrap gap-1.5">
                                    {units.links.map((l, i) => (
                                        <Link
                                            key={i}
                                            href={l.url || '#'}
                                            preserveState
                                            preserveScroll
                                            only={ONLY_LIST}
                                            className={`min-w-[36px] cursor-pointer rounded-lg px-3 py-2 text-center text-sm font-medium transition-colors ${
                                                l.active
                                                    ? 'bg-gradient-to-br from-blue-600 to-indigo-600 text-white shadow-md shadow-blue-500/30'
                                                    : 'bg-white text-slate-600 ring-1 ring-slate-200 hover:text-blue-600 hover:ring-blue-300'
                                            } ${!l.url ? 'pointer-events-none opacity-40' : ''}`}
                                            dangerouslySetInnerHTML={{ __html: l.label }}
                                        />
                                    ))}
                                </div>
                            </div>
                        )}
                    </div>
                </main>

                {/* FOOTER */}
                <footer className="mt-auto border-t border-slate-200/70 bg-white/90">
                    <div className="flex w-full items-center justify-center px-6 py-3 text-center">
                        <p className="text-xs font-medium text-slate-400">
                            © {new Date().getFullYear()} PT. Fuji Seat Indonesia
                        </p>
                    </div>
                </footer>
            </div>

            {/* TOAST SUKSES */}
            {showSuccess && (
                <Toast tone="emerald" icon="check" title="Berhasil" message={successMessage}
                    onClose={() => setShowSuccess(false)} />
            )}

            {/* TOAST ERROR */}
            {errorMessage && (
                <Toast tone="red" icon="alert" title="Gagal" message={errorMessage}
                    onClose={() => setErrorMessage('')} />
            )}

            {/* DETAIL UNIT + QR */}
            {detail && (
                <MachineDetailModal
                    unit={detail}
                    zonaOptions={zonaOptions}
                    canEdit={isAdmin}
                    onChanged={refresh}
                    onClose={() => setDetail(null)}
                />
            )}

            {/* SET ZONA (terpilih / semua hasil filter / satu divisi) */}
            {zonaOpen && (
                <ZonaModal
                    selectedIds={[...selected]}
                    totalFiltered={units.total}
                    filters={f}
                    zonaOptions={zonaOptions}
                    divisiOptions={options?.divisi ?? []}
                    divisiCounts={divisiCounts}
                    onDone={() => setSelected(new Set())}
                    onClose={() => setZonaOpen(false)}
                />
            )}
        </>
    );
}