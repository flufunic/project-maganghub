import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BarChart3, Clock3, ExternalLink, History, Target as TargetIcon, Wrench } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const card =
    'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const selectCls =
    'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10';

const angka = (n) => Number(n ?? 0).toLocaleString('id-ID');

const TABS = [
    ['pareto', 'Pareto problem'],
    ['harian', 'Harian per line'],
    ['mingguan', 'Mingguan'],
    ['activity', 'Activity perbaikan'],
    ['sparepart', 'Sparepart'],
];

/* ---------- KOMPONEN KECIL ---------- */

function Kosong({ children = 'Belum ada data RRF terverifikasi pada periode ini.' }) {
    return (
        <div className="flex flex-col items-center px-4 py-14 text-center">
            <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                <BarChart3 className="h-6 w-6" />
            </div>
            <p className="max-w-sm text-sm text-slate-500">{children}</p>
        </div>
    );
}

function Ringkas({ label, nilai, satuan, icon: Icon, tone }) {
    return (
        <div className={`${card} p-4`}>
            <div className="flex items-start justify-between gap-3">
                <div>
                    <p className="text-xs font-medium text-slate-500">{label}</p>
                    <p className="mt-1.5 text-2xl font-bold tracking-tight text-slate-900">
                        {nilai}
                        {satuan && <span className="ml-1 text-sm font-semibold text-slate-400">{satuan}</span>}
                    </p>
                </div>
                <span className={`flex h-10 w-10 items-center justify-center rounded-xl ${tone}`}>
                    <Icon className="h-5 w-5" />
                </span>
            </div>
        </div>
    );
}

/** Pareto: batang = nilai, garis = kumulatif %. SVG murni, tanpa library chart. */
/* ---------- PARETO ---------- */

const PARETO_CSS = `
    @keyframes parBar  { from { transform: scaleY(0); } to { transform: scaleY(1); } }
    @keyframes parLine { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
    @keyframes parArea { from { opacity: 0; } to { opacity: 1; } }
    @keyframes parPop  { from { opacity: 0; transform: scale(0); } to { opacity: 1; transform: scale(1); } }
    @keyframes parFade { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
    @keyframes parTip  { from { opacity: 0; transform: translateY(4px); } to { opacity: 1; transform: none; } }

    .par-bar  { transform-box: fill-box; transform-origin: bottom; animation: parBar .8s cubic-bezier(.22,1,.36,1) both; }
    .par-line { stroke-dasharray: 1; stroke-dashoffset: 1; animation: parLine 1.2s cubic-bezier(.4,0,.2,1) .55s forwards; }
    .par-area { animation: parArea .9s ease-out 1s both; }
    .par-dot  { transform-box: fill-box; transform-origin: center; animation: parPop .4s cubic-bezier(.34,1.56,.64,1) both; }
    .par-fade { animation: parFade .5s ease-out both; }
    .par-tip  { animation: parTip .15s ease-out both; pointer-events: none; }
    .par-grp  { transition: opacity .2s ease; }

    @media (prefers-reduced-motion: reduce) {
        .par-bar, .par-line, .par-area, .par-dot, .par-fade, .par-tip { animation: none !important; stroke-dashoffset: 0 !important; }
    }
`;

/** Langkah sumbu yang "bulat": 1, 2, 5, 10, 20, 50, ... */
const langkahBulat = (v) => {
    const p = Math.pow(10, Math.floor(Math.log10(Math.max(v, 1))));
    const n = v / p;

    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
};

function ParetoIsi({ data, metrik }) {
    const [aktif, setAktif] = useState(null);

    const W = 760, H = 350, L = 52, R = 52, T = 24, B = 92;
    const iw = W - L - R;
    const ih = H - T - B;

    const { puncak, ticks } = useMemo(() => {
        const maks = Math.max(...data.map((d) => d[metrik]), 1);
        const step = langkahBulat(maks / 4);
        const puncak = step * Math.ceil(maks / step);

        return { puncak, ticks: Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step) };
    }, [data, metrik]);

    const bw = iw / data.length;
    const lebarBatang = Math.min(bw * 0.62, 58);
    const yNilai = (v) => T + ih - (v / puncak) * ih;
    const yPersen = (p) => T + ih - (p / 100) * ih;
    const xTengah = (i) => L + bw * i + bw / 2;

    const titik = data.map((d, i) => [xTengah(i), yPersen(d.kumulatif)]);
    const garis = titik.map(([x, y]) => `${x},${y}`).join(' ');
    const area = `${titik[0][0]},${T + ih} ${garis} ${titik[titik.length - 1][0]},${T + ih}`;

    // Batang "vital few": sampai kumulatif pertama kali menyentuh 80%
    const batas80 = data.findIndex((d) => d.kumulatif >= 80);
    const vital = (i) => (batas80 === -1 ? true : i <= batas80);
    const miring = data.length > 5;

    const tip = aktif !== null ? data[aktif] : null;
    const TW = 168, TH = 74;
    const tipX = tip ? Math.min(Math.max(xTengah(aktif) - TW / 2, L), W - R - TW + 20) : 0;
    const tipY = tip ? Math.max(yNilai(tip[metrik]) - TH - 12, 2) : 0;

    return (
        <div>
            <style>{PARETO_CSS}</style>

            <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img" aria-label="Grafik pareto problem mesin">
                <defs>
                    <linearGradient id="parBiru" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="#3b82f6" />
                        <stop offset="100%" stopColor="#1d4ed8" />
                    </linearGradient>
                    <linearGradient id="parAbu" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="#cbd5e1" />
                        <stop offset="100%" stopColor="#94a3b8" />
                    </linearGradient>
                    <linearGradient id="parAreaFill" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="#f59e0b" stopOpacity="0.22" />
                        <stop offset="100%" stopColor="#f59e0b" stopOpacity="0" />
                    </linearGradient>
                    <filter id="parBayang" x="-20%" y="-20%" width="140%" height="150%">
                        <feDropShadow dx="0" dy="3" stdDeviation="3" floodColor="#1e3a8a" floodOpacity="0.25" />
                    </filter>
                </defs>

                {/* grid + sumbu kiri (nilai) */}
                {ticks.map((v) => (
                    <g key={v}>
                        <line x1={L} x2={W - R} y1={yNilai(v)} y2={yNilai(v)} stroke="#e2e8f0" strokeDasharray={v === 0 ? '0' : '3 4'} />
                        <text x={L - 8} y={yNilai(v) + 3} fontSize="10" textAnchor="end" fill="#94a3b8">{angka(v)}</text>
                    </g>
                ))}

                {/* sumbu kanan (persen) */}
                {[0, 25, 50, 75, 100].map((p) => (
                    <text key={p} x={W - R + 8} y={yPersen(p) + 3} fontSize="10" fill="#d97706">{p}%</text>
                ))}

                {/* garis acuan 80% */}
                <line x1={L} x2={W - R} y1={yPersen(80)} y2={yPersen(80)} stroke="#f59e0b" strokeWidth="1" strokeDasharray="5 5" opacity="0.55" />
                <text x={L + 4} y={yPersen(80) - 5} fontSize="9.5" fontWeight="600" fill="#d97706" className="par-fade" style={{ animationDelay: '1.2s' }}>
                    80%
                </text>

                {/* area di bawah kumulatif */}
                <polygon points={area} fill="url(#parAreaFill)" className="par-area" />

                {/* batang */}
                {data.map((d, i) => {
                    const cx = xTengah(i);
                    const top = yNilai(d[metrik]);
                    const tinggi = Math.max(T + ih - top, 2);
                    const redup = aktif !== null && aktif !== i;
                    const label = d.problem.length > 16 ? `${d.problem.slice(0, 15)}…` : d.problem;

                    return (
                        <g
                            key={d.problem}
                            className="par-grp cursor-pointer"
                            opacity={redup ? 0.45 : 1}
                            onMouseEnter={() => setAktif(i)}
                            onMouseLeave={() => setAktif(null)}
                            onClick={() => setAktif(aktif === i ? null : i)}
                        >
                            {/* area sentuh yang lebar, memudahkan hover/tap */}
                            <rect x={L + bw * i} y={T} width={bw} height={ih + B - 10} fill="transparent" />

                            <rect
                                className="par-bar"
                                x={cx - lebarBatang / 2}
                                y={top}
                                width={lebarBatang}
                                height={tinggi}
                                rx="6"
                                fill={vital(i) ? 'url(#parBiru)' : 'url(#parAbu)'}
                                filter={aktif === i ? 'url(#parBayang)' : undefined}
                                style={{ animationDelay: `${i * 90}ms` }}
                            />

                            <text
                                className="par-fade"
                                x={cx}
                                y={top - 7}
                                fontSize="11"
                                fontWeight="700"
                                textAnchor="middle"
                                fill="#1e293b"
                                style={{ animationDelay: `${i * 90 + 500}ms` }}
                            >
                                {angka(d[metrik])}
                            </text>

                            <text
                                className="par-fade"
                                x={cx}
                                y={T + ih + 18}
                                fontSize="10.5"
                                fontWeight={aktif === i ? 700 : 500}
                                textAnchor={miring ? 'end' : 'middle'}
                                fill={aktif === i ? '#1d4ed8' : '#475569'}
                                transform={miring ? `rotate(-32 ${cx} ${T + ih + 18})` : undefined}
                                style={{ animationDelay: `${i * 90 + 300}ms` }}
                            >
                                {label}
                            </text>
                        </g>
                    );
                })}

                {/* garis kumulatif (digambar bertahap) */}
                <polyline
                    className="par-line"
                    pathLength="1"
                    points={garis}
                    fill="none"
                    stroke="#f59e0b"
                    strokeWidth="2.5"
                    strokeLinejoin="round"
                    strokeLinecap="round"
                />

                {titik.map(([x, y], i) => (
                    <g key={i} className="par-dot" style={{ animationDelay: `${600 + (i * 1100) / Math.max(titik.length - 1, 1)}ms` }}>
                        <circle cx={x} cy={y} r={aktif === i ? 7 : 5} fill="#fff" stroke="#f59e0b" strokeWidth="2.5" style={{ transition: 'r .15s' }} />
                    </g>
                ))}

                {/* tooltip */}
                {tip && (
                    <g className="par-tip" transform={`translate(${tipX}, ${tipY})`}>
                        <rect width={TW} height={TH} rx="10" fill="#0f172a" opacity="0.94" />
                        <text x="12" y="20" fontSize="11" fontWeight="700" fill="#fff">
                            {tip.problem.length > 24 ? `${tip.problem.slice(0, 23)}…` : tip.problem}
                        </text>
                        <text x="12" y="38" fontSize="10.5" fill="#cbd5e1">{angka(tip.menit)} menit downtime</text>
                        <text x="12" y="53" fontSize="10.5" fill="#cbd5e1">{angka(tip.frekuensi)} kali kejadian</text>
                        <text x="12" y="67" fontSize="10.5" fontWeight="600" fill="#fbbf24">Kumulatif {tip.kumulatif}%</text>
                    </g>
                )}
            </svg>

            {/* legenda */}
            <div className="mt-2 flex flex-wrap items-center justify-center gap-x-5 gap-y-1.5 text-[11px] text-slate-500">
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-sm bg-gradient-to-b from-blue-500 to-blue-700" /> Penyumbang utama (sampai 80%)
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-2.5 w-2.5 rounded-sm bg-gradient-to-b from-slate-300 to-slate-400" /> Lainnya
                </span>
                <span className="inline-flex items-center gap-1.5">
                    <span className="h-0.5 w-4 rounded bg-amber-500" /> Kumulatif %
                </span>
            </div>
        </div>
    );
}

/** Pareto: batang = nilai, garis = kumulatif %. SVG murni, tanpa library chart. */
function ParetoChart({ data, metrik }) {
    if (!data.length) return <Kosong />;

    // key = metrik, jadi animasi diputar ulang tiap pindah Menit <-> Frekuensi
    return <ParetoIsi key={metrik} data={data} metrik={metrik} />;
}

const Th = ({ children, className = '' }) => (
    <th className={`whitespace-nowrap border-b border-white/10 bg-[#0b1a4d] px-3 py-3 text-left text-xs font-semibold text-white/90 ${className}`}>
        {children}
    </th>
);

const Td = ({ children, className = '' }) => (
    <td className={`border-b border-slate-100 px-3 py-2.5 text-xs text-slate-600 ${className}`}>{children}</td>
);

/* ---------- HALAMAN ---------- */

export default function Index({ laporan, filters, zonaOptions = [] }) {
    const [tab, setTab] = useState(() => {
        if (typeof window === 'undefined') return 'pareto';

        const t = new URLSearchParams(window.location.search).get('tab');

        return TABS.some(([kode]) => kode === t) ? t : 'pareto';
    });
    const [metrik, setMetrik] = useState('menit');

    const { periode, ringkasan, paretoMenit, paretoFrekuensi, harian, mingguan, perZona, activity, sparepart, target } = laporan;

    const ubahFilter = (patch) =>
        router.get('/mtc/laporan', { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

    const pareto = metrik === 'menit' ? paretoMenit : paretoFrekuensi;
    const hari = Array.from({ length: periode.hari }, (_, i) => i + 1);

    return (
        <ProduksiLayout judul="Laporan Problem Mesin" tampilNotifikasi={false}>
            <Head title="Laporan Problem Mesin" />

            <div className="space-y-4 pb-2">
                {/* HEADER */}
                <section className={`${card} flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5`}>
                    <div className="flex min-w-0 items-center gap-3.5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-500/30">
                            <BarChart3 className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h1 className="text-lg font-bold tracking-tight text-slate-900">Laporan Problem Mesin</h1>
                            <p className="mt-0.5 text-xs text-slate-500">
                                Dihitung dari RRF yang sudah terverifikasi, periode {BULAN[periode.bulan - 1]} {periode.tahun}.
                            </p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <select className={selectCls} value={filters.bulan} onChange={(e) => ubahFilter({ bulan: e.target.value })} aria-label="Bulan">
                            {BULAN.map((b, i) => (
                                <option key={b} value={i + 1}>{b}</option>
                            ))}
                        </select>
                        <input
                            type="number"
                            className={`${selectCls} w-24`}
                            value={filters.tahun}
                            min="2020"
                            max="2100"
                            onChange={(e) => e.target.value.length === 4 && ubahFilter({ tahun: e.target.value })}
                            aria-label="Tahun"
                        />
                        <select className={selectCls} value={filters.zona} onChange={(e) => ubahFilter({ zona: e.target.value })} aria-label="Zona">
                            <option value="">Semua zona</option>
                            {zonaOptions.map((z) => (
                                <option key={z.kode} value={z.kode}>{z.label}</option>
                            ))}
                        </select>
                        <Link
                            href="/mtc/laporan/history-mesin"
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                        >
                            <History className="h-4 w-4" /> History mesin
                        </Link>
                        <Link
                            href="/mtc/laporan/target"
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                        >
                            <TargetIcon className="h-4 w-4" /> Target
                        </Link>
                    </div>
                </section>

                {ringkasan.tanpa_zona > 0 && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                        <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0" />
                        <p>
                            {ringkasan.tanpa_zona} RRF belum bisa dipetakan ke zona, jadi tidak masuk hitungan per zona. Cek nama mesin dan lokasi
                            di data QMOS, atau nama line di menu Zona &amp; Mesin.
                        </p>
                    </div>
                )}

                {/* RINGKASAN */}
                <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    <Ringkas label="Total downtime" nilai={angka(ringkasan.menit)} satuan="menit" icon={Clock3} tone="bg-blue-50 text-blue-600" />
                    <Ringkas label="Jumlah kejadian" nilai={angka(ringkasan.frekuensi)} satuan="kali" icon={Wrench} tone="bg-amber-50 text-amber-600" />
                    <Ringkas label="Rata-rata per kejadian" nilai={angka(ringkasan.rata_menit)} satuan="menit" icon={BarChart3} tone="bg-emerald-50 text-emerald-600" />
                    <Ringkas label="Mesin bermasalah" nilai={angka(ringkasan.mesin)} satuan="unit" icon={AlertTriangle} tone="bg-rose-50 text-rose-600" />
                </div>

                {/* PER ZONA */}
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {perZona.map((z) => (
                        <button
                            key={z.divisi}
                            type="button"
                            onClick={() => z.zona !== '-' && ubahFilter({ zona: filters.zona === z.zona ? '' : z.zona })}
                            className={`${card} cursor-pointer p-3.5 text-left transition hover:-translate-y-0.5 ${filters.zona === z.zona ? 'ring-2 ring-blue-300/70' : ''}`}
                        >
                            <p className="text-xs font-semibold text-slate-700">{z.zona === '-' ? z.divisi : `Zona ${z.zona} - ${z.divisi}`}</p>
                            <p className="mt-1 text-lg font-bold text-slate-900">
                                {angka(z.menit)} <span className="text-xs font-medium text-slate-400">menit</span>
                            </p>
                            <p className="text-[11px] text-slate-400">{angka(z.frekuensi)} kejadian</p>
                            {z.target !== null && z.target !== undefined && (
                                <p className={`mt-0.5 text-[11px] font-semibold ${z.menit > z.target ? 'text-rose-600' : 'text-emerald-600'}`}>
                                    Target {angka(z.target)} menit
                                </p>
                            )}
                        </button>
                    ))}
                </div>

                {/* TAB */}
                <section className={`${card} overflow-hidden`}>
                    <div className="flex flex-wrap gap-1 border-b border-slate-100 px-3 pt-3">
                        {TABS.map(([kode, label]) => (
                            <button
                                key={kode}
                                type="button"
                                onClick={() => setTab(kode)}
                                className={`cursor-pointer rounded-t-lg px-4 py-2.5 text-xs font-semibold transition ${
                                    tab === kode ? 'border-b-2 border-blue-600 text-blue-700' : 'text-slate-500 hover:text-slate-800'
                                }`}
                            >
                                {label}
                            </button>
                        ))}
                    </div>

                    {/* PARETO */}
                    {tab === 'pareto' && (
                        <div className="p-4 sm:p-5">
                            <div className="mb-3 flex items-center justify-between gap-3">
                                <p className="text-xs text-slate-500">Urutan problem dari yang terbesar, garis kuning = kumulatif.</p>
                                <div className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                                    {[['menit', 'Menit'], ['frekuensi', 'Frekuensi']].map(([k, l]) => (
                                        <button
                                            key={k}
                                            type="button"
                                            onClick={() => setMetrik(k)}
                                            className={`cursor-pointer rounded-[10px] px-3 py-1.5 text-xs font-semibold transition ${
                                                metrik === k ? 'bg-white text-blue-700 shadow-sm' : 'text-slate-500'
                                            }`}
                                        >
                                            {l}
                                        </button>
                                    ))}
                                </div>
                            </div>
                            <ParetoChart data={pareto} metrik={metrik} />
                        </div>
                    )}

                    {/* HARIAN */}
                    {tab === 'harian' && (
                        harian.baris.length === 0 ? <Kosong /> : (
                            <div className="overflow-x-auto">
                                <table className="w-full border-separate border-spacing-0">
                                    <thead>
                                        <tr>
                                            <Th className="sticky left-0 z-10">Line</Th>
                                            {hari.map((h) => (
                                                <Th key={h} className="px-1.5 text-center">{h}</Th>
                                            ))}
                                            <Th className="text-right">Total</Th>
                                            <Th className="text-right">Frek.</Th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {harian.baris.map((b) => (
                                            <tr key={b.line} className="hover:bg-blue-50/40">
                                                <Td className="sticky left-0 z-10 whitespace-nowrap bg-white font-semibold text-slate-700">{b.line}</Td>
                                                {b.hari.map((m, i) => (
                                                    <Td key={i} className={`px-1.5 text-center ${m ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-300'}`}>
                                                        {m || '·'}
                                                    </Td>
                                                ))}
                                                <Td className="text-right font-bold text-slate-800">{angka(b.total)}</Td>
                                                <Td className="text-right">{angka(b.frekuensi)}</Td>
                                            </tr>
                                        ))}
                                        <tr className="bg-slate-50">
                                            <Td className="sticky left-0 z-10 bg-slate-50 font-bold text-slate-800">Total</Td>
                                            {harian.total.map((m, i) => (
                                                <Td key={i} className={`px-1.5 text-center font-semibold ${target?.ada && m > target.hari[i] ? 'bg-rose-50 text-rose-600' : 'text-slate-700'}`}>{m || ''}</Td>
                                            ))}
                                            <Td className="text-right font-bold text-slate-900">{angka(ringkasan.menit)}</Td>
                                            <Td className="text-right font-bold text-slate-900">{angka(ringkasan.frekuensi)}</Td>
                                        </tr>
                                        {target?.ada && (
                                            <tr className="bg-amber-50/60">
                                                <Td className="sticky left-0 z-10 bg-amber-50 font-bold text-amber-800">Target</Td>
                                                {target.hari.map((v, i) => (
                                                    <Td key={i} className="px-1.5 text-center font-semibold text-amber-700">{v}</Td>
                                                ))}
                                                <Td className="text-right font-bold text-amber-800">{angka(target.bulan)}</Td>
                                                <Td />
                                            </tr>
                                        )}
                                    </tbody>
                                </table>
                            </div>
                        )
                    )}

                    {/* MINGGUAN */}
                    {tab === 'mingguan' && (
                        <div className="overflow-x-auto">
                            <table className="w-full min-w-[640px] border-separate border-spacing-0">
                                <thead>
                                    <tr>
                                        <Th>Divisi</Th>
                                        {[1, 2, 3, 4, 5].map((w) => (
                                            <Th key={w} className="text-center">W{w}</Th>
                                        ))}
                                        <Th className="text-right">Total</Th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {mingguan.map((m) => (
                                        <tr key={m.divisi} className="hover:bg-blue-50/40">
                                            <Td className="font-semibold text-slate-700">{m.divisi}</Td>
                                            {m.menit.map((v, i) => (
                                                <Td key={i} className="text-center">
                                                    <span className={v ? 'font-bold text-slate-800' : 'text-slate-300'}>{v}</span>
                                                    {m.frekuensi[i] > 0 && <span className="ml-1 text-[11px] text-slate-400">({m.frekuensi[i]}x)</span>}
                                                </Td>
                                            ))}
                                            <Td className="text-right font-bold text-slate-900">{angka(m.menit.reduce((a, b) => a + b, 0))}</Td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <p className="px-4 py-3 text-[11px] text-slate-400">
                                Menit downtime, jumlah kejadian di dalam kurung. W1 = tanggal 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-28, W5 = 29 dst.
                            </p>
                        </div>
                    )}

                    {/* ACTIVITY */}
                    {tab === 'activity' && (
                        activity.length === 0 ? <Kosong /> : (
                            <div className="divide-y divide-slate-100">
                                {activity.map((a) => (
                                    <article key={a.rrf_id} className="grid gap-4 p-4 sm:p-5 lg:grid-cols-[220px_1fr_1fr_180px]">
                                        <div>
                                            <p className="text-xs font-bold text-slate-800">{a.line || '-'}</p>
                                            <p className="mt-0.5 text-[11px] text-slate-400">{a.model ? `Model ${a.model}` : a.mesin}</p>
                                            <p className="mt-0.5 break-all text-[11px] text-slate-400">{a.mesin_no ?? '-'}</p>
                                            <p className="mt-2 text-[11px] text-slate-500">{a.tanggal}</p>
                                            <span className="mt-1.5 inline-flex rounded-full bg-blue-50 px-2.5 py-0.5 text-[11px] font-semibold text-blue-700">
                                                {angka(a.menit)} menit
                                            </span>
                                        </div>

                                        <div>
                                            <p className="text-[11px] font-medium text-slate-400">Problem</p>
                                            <p className="mt-0.5 text-sm font-semibold text-slate-800">{a.problem}</p>
                                            <p className="mt-3 text-[11px] font-medium text-slate-400">Cause</p>
                                            <p className="mt-0.5 whitespace-pre-line text-xs leading-5 text-slate-600">{a.cause || '-'}</p>
                                        </div>

                                        <div>
                                            <p className="text-[11px] font-medium text-slate-400">Countermeasure</p>
                                            <p className="mt-0.5 whitespace-pre-line text-xs leading-5 text-slate-600">{a.counter_measure || '-'}</p>
                                            <p className="mt-3 text-[11px] font-medium text-slate-400">PIC</p>
                                            <p className="mt-0.5 text-xs font-semibold text-slate-700">{a.pic || '-'}</p>
                                        </div>

                                        <div>
                                            <div className="flex flex-wrap gap-1.5">
                                                {a.photos.slice(0, 4).map((f, i) => (
                                                    <a key={i} href={f.url} target="_blank" rel="noreferrer" title={`Foto ${f.tipe}`} className="relative block h-14 w-14 overflow-hidden rounded-lg border border-slate-200">
                                                        <img src={f.url} alt={`Foto ${f.tipe}`} className="h-full w-full object-cover" />
                                                        <span className="absolute inset-x-0 bottom-0 bg-slate-900/60 text-center text-[9px] font-semibold text-white">{f.tipe}</span>
                                                    </a>
                                                ))}
                                            </div>
                                            <Link href={`/mtc/rrf/${a.rrf_id}`} className="mt-2 inline-flex items-center gap-1 text-[11px] font-semibold text-blue-600 hover:underline">
                                                {a.rrf_no} <ExternalLink className="h-3 w-3" />
                                            </Link>
                                            <Link
                                                href={`/mtc/laporan/analisa/${a.rrf_id}`}
                                                className={`mt-2 inline-flex items-center rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition ${
                                                    a.ada_analisa
                                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                        : 'border-slate-200 bg-white text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700'
                                                }`}
                                            >
                                                {a.ada_analisa ? 'Lihat analisa' : 'Isi analisa'}
                                            </Link>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )
                    )}

                    {/* SPAREPART */}
                    {tab === 'sparepart' && (
                        sparepart.length === 0 ? <Kosong>Belum ada sparepart yang dicatat di RRF pada periode ini.</Kosong> : (
                            <div className="overflow-x-auto">
                                <table className="w-full min-w-[640px] border-separate border-spacing-0">
                                    <thead>
                                        <tr>
                                            <Th>Part</Th>
                                            <Th>Model / type</Th>
                                            <Th>Maker</Th>
                                            <Th className="text-right">Qty</Th>
                                            <Th className="text-right">Kali dipakai</Th>
                                            <Th>Terakhir</Th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        {sparepart.map((p, i) => (
                                            <tr key={i} className="hover:bg-blue-50/40">
                                                <Td className="font-semibold text-slate-700">{p.part_name}</Td>
                                                <Td>{p.model_type || '-'}</Td>
                                                <Td>{p.maker || '-'}</Td>
                                                <Td className="text-right font-bold text-slate-800">{angka(p.qty)}</Td>
                                                <Td className="text-right">{angka(p.kali)}</Td>
                                                <Td>{p.terakhir}</Td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </div>
                        )
                    )}
                </section>
            </div>
        </ProduksiLayout>
    );
}