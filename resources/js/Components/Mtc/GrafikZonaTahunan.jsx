import React, { useState } from 'react';

/**
 * Grafik downtime TIAP ZONA, satu tahun penuh (Jan - Des).
 * Hanya mengikuti filter TAHUN; filter bulan tidak berpengaruh.
 *
 * Data: laporan.tahunan (dari LaporanMesinService::laporanTahunan)
 *   tahunan.zona = [{ zona, divisi, menit[12], frekuensi[12], target[12] | null }]
 */

const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const card =
    'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';

const angka = (n) => Number(n ?? 0).toLocaleString('id-ID');

/** Zona -> lantai (sama dengan LaporanWeeklyService::LANTAI). */
const LANTAI = [
    { label: 'Lantai 1', zona: ['1', '2', '5'] },
    { label: 'Lantai 2', zona: ['3', '4'] },
];

const WARNA = { '1': '#2563eb', '2': '#10b981', '3': '#8b5cf6', '4': '#ec4899', '5': '#06b6d4' };

const langkahBulat = (v) => {
    const p = Math.pow(10, Math.floor(Math.log10(Math.max(v, 1))));
    const n = v / p;

    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
};

/** 12 batang + garis target putus-putus. Batang merah bila melewati target. */
function ChartTahun({ nilai, target, warna }) {
    const W = 560, H = 210, L = 44, R = 12, T = 18, B = 28;
    const iw = W - L - R;
    const ih = H - T - B;

    const maks = Math.max(...nilai, ...(target ?? [0]), 1);
    const step = langkahBulat(maks / 4);
    const puncak = step * Math.ceil(maks / step);
    const ticks = Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step);

    const y = (v) => T + ih - (v / puncak) * ih;
    const gw = iw / 12;
    const bw = Math.min(gw * 0.6, 30);
    const x = (i) => L + gw * i + gw / 2;

    const garis = target ? target.map((v, i) => `${x(i)},${y(v)}`).join(' ') : null;

    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img" aria-label="Downtime zona per bulan">
            {ticks.map((v) => (
                <g key={v}>
                    <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#e2e8f0" strokeDasharray={v === 0 ? '0' : '3 4'} />
                    <text x={L - 7} y={y(v) + 3} fontSize="9.5" textAnchor="end" fill="#94a3b8">{angka(v)}</text>
                </g>
            ))}

            {nilai.map((v, i) => {
                const lewat = target && v > target[i] && target[i] > 0;
                const top = y(v);

                return (
                    <g key={i}>
                        <rect x={x(i) - bw / 2} y={top} width={bw} height={Math.max(T + ih - top, v > 0 ? 2 : 0)} rx="4" fill={lewat ? '#f43f5e' : warna} />
                        {v > 0 && (
                            <text x={x(i)} y={top - 4} fontSize="9.5" fontWeight="700" textAnchor="middle" fill="#1e293b">{angka(v)}</text>
                        )}
                        <text x={x(i)} y={T + ih + 16} fontSize="10" textAnchor="middle" fill="#475569">{BLN[i]}</text>
                    </g>
                );
            })}

            {garis && (
                <g>
                    <polyline points={garis} fill="none" stroke="#f59e0b" strokeWidth="2" strokeDasharray="6 5" strokeLinejoin="round" />
                    {target.map((v, i) => (
                        <circle key={i} cx={x(i)} cy={y(v)} r="2.5" fill="#fff" stroke="#f59e0b" strokeWidth="1.5" />
                    ))}
                </g>
            )}
        </svg>
    );
}

function KartuZona({ z, metrik, tahun }) {
    const nilai = (metrik === 'menit' ? z.menit : z.frekuensi).map((v) => Number(v ?? 0));
    const target = metrik === 'menit' && z.target ? z.target.map((v) => Number(v ?? 0)) : null;

    const total = nilai.reduce((a, b) => a + b, 0);
    const maks = Math.max(...nilai);
    const bulanTerbesar = maks > 0 ? BLN[nilai.indexOf(maks)] : '-';
    const bulanAktif = nilai.filter((v) => v > 0).length;
    const lewat = target ? nilai.filter((v, i) => target[i] > 0 && v > target[i]).length : null;
    const satuan = metrik === 'menit' ? 'menit' : 'kali';

    return (
        <article className={`${card} p-4 sm:p-5`}>
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h3 className="text-sm font-bold text-slate-900">
                        Zona {z.zona} - {z.divisi}
                    </h3>
                    <p className="mt-0.5 text-xs text-slate-400">Januari - Desember {tahun}</p>
                </div>
                <div className="text-right">
                    <p className="text-2xl font-bold tracking-tight text-slate-900">
                        {angka(total)} <span className="text-xs font-semibold text-slate-400">{satuan}</span>
                    </p>
                    <p className="text-[11px] text-slate-400">total setahun</p>
                </div>
            </div>

            <div className="mt-3">
                <ChartTahun nilai={nilai} target={target} warna={WARNA[z.zona] ?? '#2563eb'} />
            </div>

            <div className="mt-2 flex flex-wrap gap-x-5 gap-y-1 text-[11px] text-slate-500">
                <span>Rata-rata / bulan berjalan: <b className="text-slate-700">{bulanAktif ? angka(Math.round(total / bulanAktif)) : '-'}</b></span>
                <span>Tertinggi: <b className="text-slate-700">{bulanTerbesar}</b></span>
                {lewat !== null && (
                    <span>
                        Melewati target: <b className={lewat > 0 ? 'text-rose-600' : 'text-emerald-600'}>{lewat} bulan</b>
                    </span>
                )}
                {metrik === 'menit' && !z.target && <span className="text-amber-600">Target belum diisi di menu Target Repair</span>}
            </div>
        </article>
    );
}

export default function GrafikZonaTahunan({ tahunan }) {
    const [metrik, setMetrik] = useState('menit');

    if (!tahunan?.zona?.length) {
        return <p className="px-4 py-12 text-center text-sm text-slate-400">Data grafik belum tersedia.</p>;
    }

    const zonaDari = (kode) => tahunan.zona.find((z) => String(z.zona) === kode);
    const satuan = metrik === 'menit' ? 'menit' : 'kali';

    return (
        <div className="space-y-5 p-4 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <p className="text-xs text-slate-500">
                    Downtime tiap zona selama setahun penuh ({tahunan.tahun}). Mengikuti filter <b>tahun</b> saja, filter bulan dan zona tidak berpengaruh.
                    Garis kuning = target zona, batang merah = bulan yang melewati target.
                </p>
                <div className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5">
                    {[['menit', 'Menit'], ['frekuensi', 'Frekuensi']].map(([k, l]) => (
                        <button
                            key={k}
                            type="button"
                            onClick={() => setMetrik(k)}
                            className={`cursor-pointer rounded-[10px] px-3 py-1.5 text-xs font-semibold transition ${metrik === k ? 'bg-white text-blue-700 shadow-sm' : 'text-slate-500'}`}
                        >
                            {l}
                        </button>
                    ))}
                </div>
            </div>

            {LANTAI.map((l) => {
                const daftar = l.zona.map(zonaDari).filter(Boolean);

                if (!daftar.length) return null;

                return (
                    <section key={l.label} className="space-y-3">
                        <h3 className="text-xs font-bold uppercase tracking-wider text-slate-400">{l.label}</h3>
                        <div className="grid gap-4 xl:grid-cols-2">
                            {daftar.map((z) => (
                                <KartuZona key={z.zona} z={z} metrik={metrik} tahun={tahunan.tahun} />
                            ))}
                        </div>
                    </section>
                );
            })}

            {/* rekap tabel */}
            <div className="overflow-x-auto rounded-2xl border border-slate-100">
                <table className="w-full min-w-[820px] border-separate border-spacing-0">
                    <thead>
                        <tr>
                            <th className="whitespace-nowrap border-b border-white/10 bg-[#0b1a4d] px-3 py-3 text-left text-xs font-semibold text-white/90">
                                Zona ({satuan})
                            </th>
                            {BLN.map((b) => (
                                <th key={b} className="border-b border-white/10 bg-[#0b1a4d] px-2 py-3 text-center text-xs font-semibold text-white/90">{b}</th>
                            ))}
                            <th className="border-b border-white/10 bg-[#0b1a4d] px-3 py-3 text-right text-xs font-semibold text-white/90">Total</th>
                        </tr>
                    </thead>
                    <tbody>
                        {tahunan.zona.map((z) => {
                            const n = metrik === 'menit' ? z.menit : z.frekuensi;

                            return (
                                <tr key={z.zona} className="hover:bg-blue-50/40">
                                    <td className="whitespace-nowrap border-b border-slate-100 px-3 py-2.5 text-xs font-semibold text-slate-700">
                                        Zona {z.zona} - {z.divisi}
                                    </td>
                                    {n.map((v, i) => (
                                        <td key={i} className={`border-b border-slate-100 px-2 py-2.5 text-center text-xs ${v ? 'font-semibold text-slate-700' : 'text-slate-300'}`}>
                                            {v ? angka(v) : '·'}
                                        </td>
                                    ))}
                                    <td className="border-b border-slate-100 px-3 py-2.5 text-right text-xs font-bold text-slate-900">
                                        {angka(n.reduce((a, b) => a + Number(b || 0), 0))}
                                    </td>
                                </tr>
                            );
                        })}
                    </tbody>
                </table>
            </div>
        </div>
    );
}