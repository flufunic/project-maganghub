import React, { useEffect, useRef, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BarChart3, ChevronDown, Download, FileSpreadsheet, Printer, Search, Settings, Target as TargetIcon, History } from 'lucide-react';
import TargetPopup from '../../../Components/MtcTargetPopup';
import ProduksiLayout from '../../../Components/ProduksiLayout';
import { Grafik, angka, desimal } from '../../../Components/GrafikMtc';
import MtcWeeklyPanel, { Pengaturan } from '../../../Components/MtcWeeklyPanel';
import gabungProblem, { gabungLine } from './masterProblemMesin';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-sm';
const selectCls = 'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10';
const tombol = 'inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700';
const tombolRingan = 'inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-lg px-3 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900';

const TABS = [
    ['downtime', 'Downtime tahunan'],
    ['mttr', 'MTTR & MTBF'],
    ['bulanan', 'Rekap Problem'],
    ['weeklythn', 'Efisiensi Tahunan'],
    ['weekly', 'Efisiensi Weekly'],
    ['divisi', 'Harian per Zona'],
    ['list', 'Daftar Problem'],
];

/** Warna segmen per zona (Zona 3 dan 4 dibedakan). */
const WARNA_ZONA = { '1': '#2563eb', '2': '#10b981', '3': '#8b5cf6', '4': '#ec4899', '5': '#06b6d4', lama: '#94a3b8' };
const WARNA_TAMBAHAN = ['#f59e0b', '#ef4444', '#14b8a6', '#f97316', '#6366f1', '#84cc16'];
const warnaZona = (kode) => {
    const k = String(kode);
    if (WARNA_ZONA[k]) return WARNA_ZONA[k];
    const hash = [...k].reduce((acc, ch) => acc + ch.charCodeAt(0), 0);
    return WARNA_TAMBAHAN[hash % WARNA_TAMBAHAN.length];
};

/** Warna per kelompok zona & target untuk grafik tab Weekly dan MTTR/MTBF. */
const WARNA_LANTAI = ['#2563eb', '#10b981', '#8b5cf6'];
const WARNA_TARGET = ['#f59e0b', '#ef4444', '#f97316'];

const jumlah = (a) => a.reduce((x, y) => x + Number(y || 0), 0);

const langkahBulat = (v) => {
    const p = Math.pow(10, Math.floor(Math.log10(Math.max(v, 1))));
    const n = v / p;

    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
};

const Th = ({ children, className = '' }) => (
    <th className={`whitespace-nowrap border-b border-white/10 bg-[#0b1a4d] px-3 py-3 text-left text-xs font-semibold text-white/90 ${className}`}>{children}</th>
);
const Td = ({ children, className = '' }) => (
    <td className={`border-b border-slate-100 px-3 py-2.5 text-xs text-slate-600 ${className}`}>{children}</td>
);


function Kosong({ children = 'Belum ada data RRF terverifikasi pada periode ini.' }) {
    return <p className="px-4 py-14 text-center text-sm text-slate-400">{children}</p>;
}

/** Tampil selama data tab (MTTR / Weekly / List setahun) sedang diminta ke server. */
function Memuat({ children = 'Memuat data...' }) {
    return (
        <div className="flex items-center justify-center gap-3 px-4 py-16 text-sm text-slate-400">
            <span className="h-4 w-4 animate-spin rounded-full border-2 border-slate-200 border-t-blue-500" />
            {children}
        </div>
    );
}

/**
 * Simpan nilai terakhir yang sudah dimuat. Kalau server mengirim ulang halaman tanpa prop lazy
 * (mis. setelah simpan catatan), tampilan lama tetap dipakai sampai data baru datang,
 * selama kuncinya (tahun/bulan) masih sama.
 */
function useTerakhir(nilai, kunci) {
    const ref = useRef(null);

    if (nilai !== undefined) {
        ref.current = { kunci, nilai };
    }

    if (nilai !== undefined) return nilai;

    return ref.current?.kunci === kunci ? ref.current.nilai : undefined;
}

function Toggle({ nilai, onChange, opsi }) {
    return (
        <div className="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-0.5">
            {opsi.map(([k, l]) => (
                <button key={k} type="button" onClick={() => onChange(k)} className={`cursor-pointer rounded-[10px] px-3 py-1.5 text-xs font-semibold transition ${nilai === k ? 'bg-white text-blue-700 shadow-sm' : 'text-slate-500'}`}>{l}</button>
            ))}
        </div>
    );
}

/** Satu kartu ringkasan: angka utama + rincian per zona, bisa bulan atau setahun. */
function Ringkasan({ opsi, rentang, onRentang, data, zona, onZona }) {
    const kolom = data.length === 5 ? 'lg:grid-cols-5' : 'lg:grid-cols-4';

    return (
        <section className={`${card} px-4 py-3.5 sm:px-5`}>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 className="text-sm font-bold text-slate-900">Ringkasan</h2>
                <Toggle nilai={rentang} onChange={onRentang} opsi={opsi} />
            </div>

            <dl className={`grid grid-cols-2 gap-y-4 sm:grid-cols-3 ${kolom} lg:divide-x lg:divide-slate-100`}>
                {data.map(([label, nilai, satuan]) => (
                    <div key={label} className="lg:px-5 lg:first:pl-0">
                        <dt className="text-xs text-slate-500">{label}</dt>
                        <dd className="mt-1 text-xl font-bold tracking-tight text-slate-900">
                            {nilai} <span className="text-xs font-medium text-slate-400">{satuan}</span>
                        </dd>
                    </div>
                ))}
            </dl>

            <div className="mt-4 flex flex-wrap gap-1.5 border-t border-slate-100 pt-3">
                {zona.map((z) => (
                    <button
                        key={`${z.kode}-${z.label}`}
                        type="button"
                        disabled={z.kode === '-' || rentang === 'tahun'}
                        onClick={() => onZona(z.kode)}
                        title={z.kode === '-' || rentang === 'tahun' ? undefined : 'Buka rincian harian zona ini'}
                        className="inline-flex cursor-pointer items-center gap-2 rounded-lg bg-slate-50 px-2.5 py-1.5 text-xs transition hover:bg-blue-50 disabled:cursor-default disabled:hover:bg-slate-50"
                    >
                        {z.kode !== '-' && <i className="h-2.5 w-2.5 rounded-sm" style={{ background: warnaZona(z.kode) }} />}
                        <b className="text-slate-700">{z.label}</b>
                        <span className="text-slate-500">{angka(z.menit)} mnt · {angka(z.frek)}x</span>
                    </button>
                ))}
            </div>
        </section>
    );
}

/** Menu pengaturan weekly: satu tombol, pilihan per kelompok zona. */
function MenuAtur({ buka, onToggle, daftar, onPilih, onTarget, tahun, nilai, bisaEdit }) {
    return (
        <div className="relative">
            <button type="button" onClick={onToggle} className={tombolRingan}>
                <Settings className="h-4 w-4" /> Pengaturan <ChevronDown className="h-3.5 w-3.5" />
            </button>

            {buka && (
                <>
                    <div className="fixed inset-0 z-30" onClick={onToggle} />
                    <div className="absolute right-0 z-40 mt-2 w-80 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
                        {bisaEdit && (
                            <div className="border-b border-slate-100 px-3 py-2">
                                <p className="mb-1.5 text-[11px] text-slate-400">Target total downtime</p>
                                <TargetTotal key={`${tahun}-${nilai}`} tahun={tahun} nilai={nilai} />
                            </div>
                        )}

                        <button type="button" onClick={onTarget} className="block w-full cursor-pointer rounded-lg px-3 py-2 text-left text-xs font-semibold text-slate-800 hover:bg-slate-50">
                            Target downtime per zona
                        </button>

                        {bisaEdit && (
                            <>
                                <p className="border-t border-slate-100 px-3 pb-1 pt-2 text-[11px] text-slate-400">Weekly: jumlah mesin, target, hari libur</p>
                                {daftar === undefined ? (
                                    <p className="px-3 py-2 text-xs text-slate-400">Memuat...</p>
                                ) : daftar.map((w) => (
                                    <button key={w.periode.lantai} type="button" onClick={() => onPilih(w.periode.lantai)} className="block w-full cursor-pointer rounded-lg px-3 py-2 text-left hover:bg-slate-50">
                                        <span className="block text-xs font-semibold text-slate-800">{w.lantai.label}</span>
                                        <span className="block text-[11px] text-slate-400">{w.lantai.rincian}</span>
                                    </button>
                                ))}
                            </>
                        )}
                    </div>
                </>
            )}
        </div>
    );
}

/** Kelompok zona lengkap dengan nama divisi & line (pengganti sebutan "Lantai 1/2"). */
function RincianZona({ data, warna = WARNA_LANTAI }) {
    if (!Array.isArray(data) || !data.length) return null;

    return (
        <div className="mb-3 flex flex-wrap gap-2">
            {data.map((l, i) => (
                <span key={l.label} className="inline-flex flex-wrap items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-[11px] text-slate-600">
                    <i className="h-2.5 w-2.5 rounded-sm" style={{ background: warna[i % 3] }} />
                    <b className="text-slate-700">{l.label}</b>
                    <span>{l.rincian}</span>
                </span>
            ))}
        </div>
    );
}

/* ---------- GRAFIK BATANG BERTUMPUK PER ZONA ---------- */

function ChartZona({ zona, metrik, target, jajar = false }) {
    const W = 760, H = 310, L = 50, R = 14, T = 24, B = 30;
    const iw = W - L - R, ih = H - T - B, gw = iw / 12;

    const total = BLN.map((_, i) => zona.reduce((a, z) => a + Number(z[metrik][i] || 0), 0));
    const nilai = jajar ? zona.flatMap((z) => z[metrik].map(Number)) : total;
    const maks = Math.max(...nilai, ...(target ?? [0]), 1);
    const step = langkahBulat(maks / 4);
    const puncak = step * Math.ceil(maks / step);
    const ticks = Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step);

    const y = (v) => T + ih - (v / puncak) * ih;
    const x = (i) => L + gw * i + gw / 2;
    const bw = jajar ? (gw * 0.86) / zona.length : Math.min(gw * 0.62, 38);

    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img" aria-label="Downtime per zona per bulan">
            {ticks.map((v) => (
                <g key={v}>
                    <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#e2e8f0" strokeDasharray={v === 0 ? '0' : '3 4'} />
                    <text x={L - 7} y={y(v) + 3} fontSize="9.5" textAnchor="end" fill="#94a3b8">{angka(v)}</text>
                </g>
            ))}

            {BLN.map((b, i) => {
                let acc = 0;

                return (
                    <g key={b}>
                        {zona.map((z, n) => {
                            const v = Number(z[metrik][i] || 0);
                            if (!v) return null;

                            const kiri = jajar ? x(i) - (bw * zona.length) / 2 + bw * n : x(i) - bw / 2;
                            const atas = y(jajar ? v : acc + v);
                            const tinggi = Math.max(y(jajar ? 0 : acc) - atas, 1.5);
                            acc += v;

                            return (
                                <g key={z.kode}>
                                    <rect x={kiri} y={atas} width={bw} height={tinggi} fill={warnaZona(z.kode)} stroke="#fff" strokeWidth="0.8">
                                        <title>{`${z.label}: ${angka(v)} ${metrik === 'menit' ? 'menit' : 'kali'}`}</title>
                                    </rect>
                                    {jajar && (
                                        <text x={kiri + bw / 2} y={atas - 3} fontSize="7.5" textAnchor="middle" fill={target && v > target[i] ? '#e11d48' : '#475569'}>{angka(v)}</text>
                                    )}
                                </g>
                            );
                        })}
                        {!jajar && total[i] > 0 && (
                            <text x={x(i)} y={y(total[i]) - 5} fontSize="9.5" fontWeight="700" textAnchor="middle" fill={target && total[i] > target[i] ? '#e11d48' : '#1e293b'}>{angka(total[i])}</text>
                        )}
                        <text x={x(i)} y={T + ih + 16} fontSize="10" textAnchor="middle" fill="#475569">{b}</text>
                    </g>
                );
            })}

            {target && (
                <polyline points={target.map((v, i) => `${x(i)},${y(v)}`).join(' ')} fill="none" stroke="#ef4444" strokeWidth="2" strokeDasharray="6 5" />
            )}
        </svg>
    );
}

/* ---------- PARETO SATU ZONA (batang + garis kumulatif) ---------- */

const potong = (s, n = 20) => (s.length > n ? `${s.slice(0, n - 1)}…` : s);

function ParetoChart({ data, metrik, warna, label, warnaDivisi }) {
    const W = 780, H = 340, L = 52, R = 46, T = 26, B = 110;
    const iw = W - L - R;
    const ih = H - T - B;
    const satuan = metrik === 'menit' ? 'menit' : 'kali';

    const nilai = (p) => Number(metrik === 'menit' ? p.menit : p.frekuensi) || 0;
    const total = data.map(nilai);
    const maks = Math.max(...total, 1);
    const step = langkahBulat(maks / 4);
    const puncak = step * Math.ceil(maks / step);
    const ticks = Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step);

    const y = (v) => T + ih - (v / puncak) * ih;
    const yPersen = (v) => T + ih - (v / 100) * ih;
    const gw = iw / Math.max(data.length, 1);
    const bw = Math.min(gw * 0.6, 54);
    const x = (i) => L + gw * i + gw / 2;

    const garis = data.map((p, i) => `${x(i)},${yPersen(Number(p.kumulatif) || 0)}`).join(' ');
    const daftarDivisi = warnaDivisi ? [...new Set(data.flatMap((p) => (p.per_divisi ?? []).map((d) => d.divisi)))] : [];

    return (
        <div>
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img" aria-label={`Pareto problem ${label}`}>
                {ticks.map((v) => (
                    <g key={v}>
                        <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#e2e8f0" strokeDasharray={v === 0 ? '0' : '3 4'} />
                        <text x={L - 7} y={y(v) + 3} fontSize="9.5" textAnchor="end" fill="#94a3b8">{angka(v)}</text>
                    </g>
                ))}

                {[0, 25, 50, 75, 100].map((v) => (
                    <text key={v} x={W - R + 7} y={yPersen(v) + 3} fontSize="9.5" fill="#f59e0b">{v}%</text>
                ))}

                {data.map((p, i) => {
                    const bagian = warnaDivisi ? p.per_divisi ?? [] : [p];
                    let acc = 0;

                    return (
                        <g key={`${p.problem}-${i}`}>
                            {bagian.map((d, n) => {
                                const v = nilai(d);

                                if (!v) return null;

                                const atas = y(acc + v);
                                const tinggi = Math.max(y(acc) - atas, 1.5);

                                acc += v;

                                return (
                                    <rect key={n} x={x(i) - bw / 2} y={atas} width={bw} height={tinggi} fill={warnaDivisi ? warnaDivisi(d.divisi) : warna}>
                                        <title>{`${p.problem}${warnaDivisi ? ` · ${d.divisi}` : ''}: ${angka(v)} ${satuan}`}</title>
                                    </rect>
                                );
                            })}

                            <text x={x(i)} y={y(total[i]) - 5} fontSize="9.5" fontWeight="700" textAnchor="middle" fill="#1e293b">{angka(total[i])}</text>

                            <text x={x(i)} y={T + ih + 14} fontSize="10" textAnchor="end" fill="#475569" transform={`rotate(-35 ${x(i)} ${T + ih + 14})`}>
                                {potong(p.problem)}
                                <title>{p.problem}</title>
                            </text>
                        </g>
                    );
                })}

                <polyline points={garis} fill="none" stroke="#f59e0b" strokeWidth="2" strokeLinejoin="round" />
                {data.map((p, i) => (
                    <g key={i}>
                        <circle cx={x(i)} cy={yPersen(Number(p.kumulatif) || 0)} r="3" fill="#fff" stroke="#f59e0b" strokeWidth="1.8" />
                        <text x={x(i)} y={yPersen(Number(p.kumulatif) || 0) - 7} fontSize="9" fontWeight="600" textAnchor="middle" fill="#b45309">{p.kumulatif}%</text>
                    </g>
                ))}
            </svg>

            <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1.5 text-[11px] text-slate-600">
                {warnaDivisi ? (
                    daftarDivisi.map((d) => (
                        <span key={d} className="inline-flex items-center gap-1.5">
                            <i className="h-2.5 w-2.5 rounded-sm" style={{ background: warnaDivisi(d) }} /> {d}
                        </span>
                    ))
                ) : (
                    <span className="inline-flex items-center gap-1.5">
                        <i className="h-2.5 w-2.5 rounded-sm" style={{ background: warna }} /> {metrik === 'menit' ? 'Downtime (menit)' : 'Frekuensi (kali)'}
                    </span>
                )}
                <span className="inline-flex items-center gap-1.5"><i className="h-0.5 w-4 bg-amber-500" /> Kumulatif (%)</span>
            </div>
        </div>
    );
}

/* ---------- PARETO 10 TERATAS, MASING-MASING ZONA ---------- */

export function ParetoPerZona({ paretoZona, tahun }) {
    const [metrik, setMetrik] = useState('menit');
    const [kode, setKode] = useState(() => (paretoZona.find((z) => z.total_frekuensi > 0) ?? paretoZona[0])?.kode);

    if (!paretoZona?.length) return <Kosong>Data pareto belum tersedia.</Kosong>;

    const z = paretoZona.find((p) => p.kode === kode) ?? paretoZona[0];
    const data = z[metrik] ?? [];

    return (
        <section className="[content-visibility:auto] [contain-intrinsic-size:auto_600px]">
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="text-sm font-bold text-slate-900">Pareto problem 10 teratas per zona · Setahun {tahun}</h3>
                    <p className="mt-0.5 text-xs text-slate-400">10 besar tiap zona, dari seluruh RRF Januari - Desember (tidak ikut filter bulan).</p>
                </div>
                <Toggle nilai={metrik} onChange={setMetrik} opsi={[['menit', 'Menit'], ['frekuensi', 'Frekuensi']]} />
            </div>

            <div className="mb-3 flex flex-wrap gap-2">
                {paretoZona.map((p) => (
                    <button
                        key={p.kode}
                        type="button"
                        onClick={() => setKode(p.kode)}
                        className={`cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition ${z.kode === p.kode ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'}`}
                    >
                        <i className="mr-1.5 inline-block h-2.5 w-2.5 rounded-sm align-middle" style={{ background: warnaZona(p.kode) }} />
                        {p.label}
                        <span className="ml-1.5 font-medium text-slate-400">{angka(p.total_menit)} mnt · {angka(p.total_frekuensi)}x</span>
                    </button>
                ))}
            </div>

            {data.length ? (
                <>
                    <ParetoChart data={data} metrik={metrik} warna={warnaZona(z.kode)} label={z.label} />

                    <div className="mt-3 overflow-x-auto rounded-2xl border border-slate-100">
                        <table className="w-full min-w-[620px] border-separate border-spacing-0">
                            <thead>
                                <tr>
                                    <Th className="w-10 text-center">No</Th>
                                    <Th>Problem · {z.label}</Th>
                                    <Th className="text-right">Menit</Th>
                                    <Th className="text-right">Kali</Th>
                                    <Th className="text-right">Kumulatif</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.map((p, i) => (
                                    <tr key={`${p.problem}-${i}`} className="hover:bg-blue-50/40">
                                        <Td className="text-center font-semibold text-slate-400">{i + 1}</Td>
                                        <Td className="min-w-[220px] font-semibold text-slate-800">{p.problem}</Td>
                                        <Td className="text-right font-bold text-slate-800">{angka(p.menit)}</Td>
                                        <Td className="text-right">{angka(p.frekuensi)}</Td>
                                        <Td className="text-right">{p.kumulatif}%</Td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            ) : (
                <Kosong>Belum ada RRF terverifikasi untuk {z.label} pada tahun {tahun}.</Kosong>
            )}
        </section>
    );
}

const KODE_DIVISI = { Headrest: '1', Saidan: '2', Sewing: '3', Utility: '5' };
const warnaDivisi = (nama) => warnaZona(KODE_DIVISI[nama] ?? nama);

export function ParetoSemua({ data, tahun }) {
    const [metrik, setMetrik] = useState('menit');
    const baris = data?.[metrik] ?? [];

    return (
        <section>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h3 className="text-sm font-bold text-slate-900">Pareto 10 teratas semua zona · Setahun {tahun}</h3>
                <Toggle nilai={metrik} onChange={setMetrik} opsi={[['menit', 'Menit'], ['frekuensi', 'Frekuensi']]} />
            </div>
            {baris.length ? (
                <>
                    <ParetoChart data={baris} metrik={metrik} warnaDivisi={warnaDivisi} label="semua zona" />

                    <div className="mt-3 overflow-x-auto rounded-2xl border border-slate-100">
                        <table className="w-full min-w-[620px] border-separate border-spacing-0">
                            <thead>
                                <tr>
                                    <Th className="w-10 text-center">No</Th>
                                    <Th>Problem</Th>
                                    <Th className="text-right">Menit</Th>
                                    <Th className="text-right">Kali</Th>
                                    <Th className="text-right">Kumulatif</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {baris.map((p, i) => (
                                    <tr key={`${p.problem}-${i}`} className="hover:bg-blue-50/40">
                                        <Td className="text-center font-semibold text-slate-400">{i + 1}</Td>
                                        <Td className="min-w-[220px] font-semibold text-slate-800">{p.problem}</Td>
                                        <Td className="text-right font-bold text-slate-800">{angka(p.menit)}</Td>
                                        <Td className="text-right">{angka(p.frekuensi)}</Td>
                                        <Td className="text-right">{p.kumulatif}%</Td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                </>
            ) : <Kosong />}
        </section>
    );
}

export function DowntimeZona({ zonaTahun }) {

    
    const [metrik, setMetrik] = useState('menit');

    if (!zonaTahun?.zona?.length) return <Kosong>Data zona belum tersedia.</Kosong>;

    const { zona, total, tahun, target_default: def } = zonaTahun;
    const target = metrik === 'menit' ? total.target : null;
    const satuan = metrik === 'menit' ? 'menit' : 'kali';

    const batas = Number(tahun) === 2026 ? 307 : null;
    const kelompok = zona.filter((z) => z.kode !== 'lama');

    return (
        <section className="[content-visibility:auto] [contain-intrinsic-size:auto_600px]">
            <div className="mb-2 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="text-sm font-bold text-slate-900">Downtime per zona {tahun} ({satuan})</h3>
                    <p className="mt-0.5 text-xs text-slate-400">
                        Garis kuning = target, angka merah = melewati target.
                        {metrik === 'menit' && <> Tanpa target di menu Target Repair dipakai default {def} menit/hari.</>}
                    </p>
                </div>
                <Toggle nilai={metrik} onChange={setMetrik} opsi={[['menit', 'Menit'], ['frekuensi', 'Frekuensi']]} />
            </div>

            <ChartZona zona={batas ? kelompok : zona} metrik={metrik} jajar={!!batas}
                target={batas && metrik === 'menit' ? Array(12).fill(batas) : target} />

            <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1.5 text-[11px] text-slate-600">
                {zona.map((z) => (
                    <span key={z.kode} className="inline-flex items-center gap-1.5">
                        <i className="h-2.5 w-2.5 rounded-sm" style={{ background: warnaZona(z.kode) }} /> {z.label}
                    </span>
                ))}
            </div>

            <div className="mt-3 overflow-x-auto rounded-2xl border border-slate-100">
                <table className="w-full min-w-[860px] border-separate border-spacing-0">
                    <thead>
                        <tr>
                            <Th>Zona ({satuan})</Th>
                            {BLN.map((b) => <Th key={b} className="px-2 text-center">{b}</Th>)}
                            <Th className="text-right">Total</Th>
                        </tr>
                    </thead>
                    <tbody>
                        {zona.map((z) => (
                            <tr key={z.kode} className="hover:bg-blue-50/40">
                                <Td className="whitespace-nowrap font-semibold text-slate-700">
                                    <i className="mr-1.5 inline-block h-2.5 w-2.5 rounded-sm align-middle" style={{ background: warnaZona(z.kode) }} />
                                    {z.label}
                                </Td>
                                {z[metrik].map((v, i) => {
                                    const lewat = metrik === 'menit' && z.target[i] > 0 && v > z.target[i];

                                    return <Td key={i} className={`px-2 text-center ${v ? 'font-semibold' : 'text-slate-300'} ${lewat ? 'bg-rose-50 !text-rose-600' : ''}`}>{v ? angka(v) : '·'}</Td>;
                                })}
                                <Td className="text-right font-bold text-slate-900">{angka(jumlah(z[metrik]))}</Td>
                            </tr>
                        ))}
                        <tr className="bg-slate-50">
                            <Td className="font-bold text-slate-800">TOTAL</Td>
                            {total[metrik].map((v, i) => (
                                <Td key={i} className={`px-2 text-center font-semibold ${metrik === 'menit' && total.target[i] > 0 && v > total.target[i] ? 'bg-rose-50 text-rose-600' : 'text-slate-700'}`}>{v ? angka(v) : '·'}</Td>
                            ))}
                            <Td className="text-right font-bold text-slate-900">{angka(jumlah(total[metrik]))}</Td>
                        </tr>
                        {metrik === 'menit' && batas && (
                            <tr className="bg-rose-50/60">
                                <Td className="font-bold text-rose-700">TARGET PER ZONA</Td>
                                {BLN.map((b) => <Td key={b} className="px-2 text-center font-semibold text-rose-600">{batas}</Td>)}
                                <Td className="text-right font-bold text-rose-700">{angka(batas * 12)}</Td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/* ---------- TAB MTTR & MTBF (grafik dipisah per kelompok zona) ---------- */

export function MttrMtbf({ data, tahun }) {
    if (!data) return <Kosong>Data MTTR dan MTBF belum tersedia.</Kosong>;

    const nol = (a) => a.map((v) => v ?? 0);

    const baris = [
        ['Downtime semua zona (menit)', data.total.downtime, angka],
        ['Frekuensi semua zona (kali)', data.total.frekuensi, angka],
        ['MTTR semua zona (menit)', data.total.mttr, desimal, data.total.target_mttr],
        ['MTBF semua zona (menit)', data.total.mtbf, desimal, data.total.target_mtbf, true],
        ...data.lantai.flatMap((l) => [
            ...l.mttr_zona.map((z) => [`MTTR ${z.label} (menit)`, z.mttr, desimal, l.target_mttr]),
            ...(l.mtbf_zona.length ? l.mtbf_zona : [l]).map((z) => [`MTBF ${z.label} (menit)`, z.mtbf, desimal, l.target_mtbf, true]),
        ]),
    ];

    return (
        <section className="[content-visibility:auto] [contain-intrinsic-size:auto_600px]">
            <h3 className="mb-2 text-sm font-bold text-slate-900">MTTR &amp; MTBF per zona {tahun}</h3>

            <RincianZona data={data.lantai} />

            <div className="space-y-5">
                {data.lantai.map((l, i) => (
                    <div key={l.kode} className="rounded-2xl border border-slate-100 p-3 sm:p-4">
                        <div className="mb-3 flex flex-wrap items-center gap-2">
                            <i className="h-3 w-3 rounded-sm" style={{ background: WARNA_LANTAI[i % 3] }} />
                            <h4 className="text-sm font-bold text-slate-900">{l.label}</h4>
                            <span className="text-[11px] text-slate-400">{l.rincian}</span>
                        </div>

                        <div className="grid gap-4 lg:grid-cols-2">
                            <div>
                                <h5 className="text-xs font-bold text-slate-800">MTTR (menit / kejadian)</h5>
                                {l.mttr_zona.map((z) => (
                                    <div key={z.kode}>
                                        <p className="text-[11px] font-semibold text-slate-600">{z.label}</p>
                                        <Grafik labels={BLN} seri={[{ nama: `MTTR ${z.label}`, warna: warnaZona(z.kode), nilai: nol(z.mttr) }]} garis={[{ nama: 'Target MTTR', warna: '#f59e0b', nilai: l.target_mttr }]} fmt={desimal} />
                                    </div>
                                ))}
                            </div>
                            <div>
                                <h5 className="text-xs font-bold text-slate-800">MTBF (menit / kejadian)</h5>
                                {(l.mtbf_zona.length ? l.mtbf_zona : [l]).map((z) => (
                                    <div key={z.label}>
                                        <p className="text-[11px] font-semibold text-slate-600">{z.label}</p>
                                        <Grafik labels={BLN} seri={[{ nama: `MTBF ${z.label}`, warna: z.mttr_zona ? WARNA_LANTAI[i % 3] : warnaZona(z.kode), nilai: nol(z.mtbf) }]} garis={[{ nama: 'Target MTBF', warna: '#f59e0b', nilai: l.target_mtbf }]} fmt={desimal} />
                                    </div>
                                ))}
                            </div>
                        </div>
                    </div>
                ))}
            </div>

            <div className="mt-4 overflow-x-auto rounded-2xl border border-slate-100">
                <table className="w-full min-w-[820px] border-separate border-spacing-0">
                    <thead>
                        <tr>
                            <Th>Indikator</Th>
                            {BLN.map((b) => <Th key={b} className="px-2 text-center">{b}</Th>)}
                        </tr>
                    </thead>
                    <tbody>
                        {baris.map(([label, arr, fmt, tgt, naik]) => (
                            <tr key={label} className="hover:bg-blue-50/40">
                                <Td className="whitespace-nowrap font-semibold text-slate-700">{label}</Td>
                                {arr.map((v, i) => {
                                    const lewat = tgt && v != null && tgt[i] > 0 && (naik ? v < tgt[i] : v > tgt[i]);

                                    return <Td key={i} className={`px-2 text-center ${v ? 'font-semibold' : 'text-slate-300'} ${lewat ? 'bg-rose-50 !text-rose-600' : ''}`}>{v ? fmt(v) : '·'}</Td>;
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/* ---------- TAB WEEKLY: GRAFIK (multi kelompok zona) ---------- */

/**
 * Grafik banyak seri. nilai null = tidak digambar. `labels` bebas (12 bulan atau W1..W5).
 * Mode garis (default): tiap seri berupa garis + titik.
 * Mode `batang`: seri biasa jadi batang berdampingan per label (cocok untuk data bulanan yang jarang),
 * seri `putus` (target) tetap garis putus-putus.
 */
function GrafikGaris({ seri, labels = BLN, fmt = desimal, batasAtas = null, batang = false }) {
    const W = 560, H = 240, L = 46, R = 14, T = 14, B = 26;
    const iw = W - L - R;
    const ih = H - T - B;
    const n = labels.length;

    const semua = seri.flatMap((s) => s.nilai).filter((v) => v != null).map(Number);

    if (!semua.length) return <Kosong>Belum ada data pada periode ini.</Kosong>;

    let lo = Math.min(...semua);
    let hi = Math.max(...semua);

    if (lo === hi) {
        lo -= 1;
        hi += 1;
    }

    const pad = (hi - lo) * 0.15;

    lo -= pad;
    hi += pad;

    if (batasAtas != null) hi = Math.min(hi, batasAtas);

    const persen = batasAtas === 100;

    if (persen) {
        lo = 0;
        hi = 100;
    } else if (batang) {
        lo = 0;
    }

    const dasar = T + ih;
    const gw = iw / n;
    const batangSeri = seri.filter((s) => !s.putus);
    const bw = Math.min((gw * 0.72) / Math.max(batangSeri.length, 1), 22);

    const y = (v) => T + ih - ((v - lo) / (hi - lo)) * ih;
    const x = (i) => (batang ? L + gw * i + gw / 2 : L + (n > 1 ? (iw / (n - 1)) * i : iw / 2));
    const ticks = persen ? [0, 20, 40, 60, 80, 100] : Array.from({ length: 5 }, (_, i) => lo + ((hi - lo) * i) / 4);

    const segmen = (nilai) => {
        const out = [];
        let cur = [];

        nilai.forEach((v, i) => {
            if (v == null) {
                if (cur.length) out.push(cur);

                cur = [];
            } else {
                cur.push([x(i), y(Number(v))]);
            }
        });

        if (cur.length) out.push(cur);

        return out;
    };

    return (
        <div>
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img">
                {ticks.map((v, i) => (
                    <g key={i}>
                        <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#e2e8f0" strokeDasharray={i === 0 ? '0' : '3 4'} />
                        <text x={L - 7} y={y(v) + 3} fontSize="9.5" textAnchor="end" fill="#94a3b8">{fmt(v)}</text>
                    </g>
                ))}

                {labels.map((b, i) => <text key={b} x={x(i)} y={T + ih + 16} fontSize="10" textAnchor="middle" fill="#475569">{b}</text>)}

                {batang && batangSeri.map((s, k) => (
                    <g key={s.nama}>
                        {s.nilai.map((v, i) => {
                            if (v == null) return null;

                            const atas = Math.min(y(Number(v)), dasar - 1.5);

                            return (
                                <rect key={i} x={x(i) - (bw * batangSeri.length) / 2 + bw * k} y={atas} width={Math.max(bw - 1, 1)} height={dasar - atas} rx="2" fill={s.warna}>
                                    <title>{`${s.nama} ${labels[i]}: ${fmt(v)}`}</title>
                                </rect>
                            );
                        })}
                    </g>
                ))}

                {seri.map((s) => (batang && !s.putus ? null : (
                    <g key={s.nama}>
                        {segmen(s.nilai).map((pts, k) => (
                            <polyline key={k} points={pts.map((p) => p.join(',')).join(' ')} fill="none" stroke={s.warna} strokeWidth="2" strokeDasharray={s.putus ? '6 5' : '0'} strokeLinejoin="round" />
                        ))}
                        {!s.putus && s.nilai.map((v, i) => v == null ? null : (
                            <circle key={i} cx={x(i)} cy={y(Number(v))} r="3" fill="#fff" stroke={s.warna} strokeWidth="1.8">
                                <title>{`${s.nama} ${labels[i]}: ${fmt(v)}`}</title>
                            </circle>
                        ))}
                    </g>
                )))}
            </svg>

            <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1.5 text-[11px] text-slate-600">
                {seri.map((s) => (
                    <span key={s.nama} className="inline-flex items-center gap-1.5">
                        <i className={batang && !s.putus ? 'h-2.5 w-2.5 rounded-sm' : 'h-0.5 w-4'} style={{ background: s.warna }} /> {s.nama}
                    </span>
                ))}
            </div>
        </div>
    );
}

/** Garis target: satu garis kalau semua kelompok sama, kalau beda satu garis per kelompok. */
const seriTarget = (list, ambil) => {
    const ref = ambil(list[0]);
    const sama = list.every((l) => ambil(l).every((v, i) => v === ref[i]));

    if (sama) return [{ nama: 'Target', warna: WARNA_TARGET[0], nilai: ref, putus: true }];

    return list.map((l, i) => ({ nama: `Target ${l.label}`, warna: WARNA_TARGET[i % 3], nilai: ambil(l), putus: true }));
};

const BlokGrafik = ({ judul, ket, children }) => (
    <div className="rounded-2xl border border-slate-100 p-3">
        <h4 className="text-sm font-bold text-slate-900">{judul}</h4>
        <p className="mb-1 text-[11px] text-slate-400">{ket}</p>
        {children}
    </div>
);

/* ---------- WEEKLY TAHUNAN: semua kelompok zona sekaligus ---------- */

export function WeeklyTahunan({ data }) {
    if (!Array.isArray(data) || !data.length) return null;

    const tahun = data[0].tahun;

    const grafik = (kunci, kunciTarget) => [
        ...data.map((l, i) => ({ nama: l.label, warna: WARNA_LANTAI[i % 3], nilai: l[kunci] })),
        ...seriTarget(data, (l) => l[kunciTarget]),
    ];

    const baris = data.flatMap((l) => [
        [`${l.label} · Eff. mesin (%)`, l.eff_mesin, l.target_eff_mesin],
        [`${l.label} · Eff. waktu (%)`, l.eff_waktu, l.target_eff_waktu],
    ]);

    return (
        <section className="border-b border-slate-100 p-4 [content-visibility:auto] [contain-intrinsic-size:auto_500px] sm:p-5">
            <h3 className="mb-0.5 text-sm font-bold text-slate-900">Grafik tahunan {tahun} · {data.map((l) => l.label).join(' & ')}</h3>
            <p className="mb-3 text-xs text-slate-400">Target diambil dari pengaturan weekly tiap bulan. Bulan tanpa RRF tidak digambar.</p>

            <RincianZona data={data} />

            <div className="grid gap-4 lg:grid-cols-2">
                <BlokGrafik judul="Efisiensi mesin (%)" ket="Batang = per bulan, garis kuning = target.">
                    <GrafikGaris batang batasAtas={100} seri={grafik('eff_mesin', 'target_eff_mesin')} />
                </BlokGrafik>
                <BlokGrafik judul="Efisiensi waktu (%)" ket="Batang = per bulan, garis kuning = target.">
                    <GrafikGaris batang batasAtas={100} seri={grafik('eff_waktu', 'target_eff_waktu')} />
                </BlokGrafik>
            </div>

            <div className="mt-3 overflow-x-auto rounded-2xl border border-slate-100">
                <table className="w-full min-w-[820px] border-separate border-spacing-0">
                    <thead>
                        <tr>
                            <Th>Indikator</Th>
                            {BLN.map((b) => <Th key={b} className="px-2 text-center">{b}</Th>)}
                        </tr>
                    </thead>
                    <tbody>
                        {baris.map(([label, arr, tgt]) => (
                            <tr key={label} className="hover:bg-blue-50/40">
                                <Td className="whitespace-nowrap font-semibold text-slate-700">{label}</Td>
                                {arr.map((v, i) => {
                                    const lewat = v != null && tgt[i] != null && v < tgt[i];

                                    return (
                                        <Td key={i} className={`px-2 text-center ${v != null ? 'font-semibold' : 'text-slate-300'} ${lewat ? 'bg-rose-50 !text-rose-600' : ''}`}>
                                            {v != null ? desimal(v) : '·'}
                                        </Td>
                                    );
                                })}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/* ---------- WEEKLY MINGGUAN: W1..W5 bulan terpilih, semua kelompok zona ---------- */

function WeeklyMingguan({ data, periode }) {
    if (!Array.isArray(data) || !data.length || !data[0].minggu.length) return null;

    const labels = data[0].minggu.map((w) => `W${w.minggu}`);

    const grafik = (kunci, kunciTarget) => [
        ...data.map((l, i) => ({ nama: l.label, warna: WARNA_LANTAI[i % 3], nilai: l.minggu.map((w) => w[kunci]) })),
        ...seriTarget(data.map((l) => ({ ...l, t: labels.map(() => l[kunciTarget]) })), (l) => l.t),
    ];

    return (
        <section className="border-b border-slate-100 p-4 [content-visibility:auto] [contain-intrinsic-size:auto_500px] sm:p-5">
            <h3 className="mb-0.5 text-sm font-bold text-slate-900">Grafik mingguan · {BULAN[periode.bulan - 1]} {periode.tahun}</h3>
            <p className="mb-3 text-xs text-slate-400">W1 = tgl 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-28, W5 = 29 dst.</p>

            <RincianZona data={data} />

            <div className="grid gap-4 lg:grid-cols-2">
                <BlokGrafik judul="Efisiensi mesin (%)" ket="Garis kuning = target.">
                    <GrafikGaris  batang labels={labels} batasAtas={100} seri={grafik('eff_mesin', 'target_eff_mesin')} />
                </BlokGrafik>
                <BlokGrafik judul="Efisiensi waktu (%)" ket="Garis kuning = target.">
                    <GrafikGaris  batang labels={labels} batasAtas={100} seri={grafik('eff_waktu', 'target_eff_waktu')} />
                </BlokGrafik>
            </div>
        </section>
    );
}

/* ---------- GRAFIK DOWNTIME 3 TAHUN ---------- */
const WARNA_THN = ['#10b981', '#94a3b8', '#2563eb']; // lama -> terbaru

/** Garis melengkung halus, tidak melewati nilai titiknya. */
const garisHalus = (pts) =>
    pts.reduce((d, [x, y], i) => {
        if (!i) return `M${x},${y}`;
        const [px, py] = pts[i - 1];
        const m = (px + x) / 2;
        return `${d} C${m},${py} ${m},${y} ${x},${y}`;
    }, '');

export const GrafikTahunan = React.memo(function GrafikTahunan({ data }) {
    const [sembunyi, setSembunyi] = useState({});
    const list = (data ?? []).slice(-3);
    const n = list.length;
    if (!n) return null;

    const warna = WARNA_THN.slice(-n);
    const kini = list[n - 1];
    const seri = [
        ...list.map((t, i) => ({ id: `a${t.tahun}`, nama: `${t.tahun}`, warna: warna[i], nilai: t.menit, batang: i === n - 1 })),
        ...list.map((t, i) => ({ id: `t${t.tahun}`, nama: `Target ${t.tahun}`, warna: i === n - 1 ? '#f59e0b' : warna[i], nilai: t.target ?? [], target: true })),
    ];
    const tampil = seri.filter((s) => !sembunyi[s.id]);

    const W = 960, H = 340, L = 48, R = 12, T = 24, B = 30;
    const iw = W - L - R, ih = H - T - B, gw = iw / 12;
    const maks = Math.max(1, ...tampil.flatMap((s) => s.nilai.map(Number)));
    const step = langkahBulat(maks / 4);
    const puncak = step * Math.ceil(maks / step);
    const x = (i) => L + gw * i + gw / 2;
    const y = (v) => T + ih - (Number(v || 0) / puncak) * ih;
    const bw = Math.min(gw * 0.5, 40);

    return (
        <div>
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img" aria-label="Downtime per bulan, 3 tahun terakhir">
                <defs>
                    <linearGradient id="batangKini" x1="0" y1="0" x2="0" y2="1">
                        <stop offset="0%" stopColor="#3b82f6" />
                        <stop offset="100%" stopColor="#1e40af" />
                    </linearGradient>
                </defs>

                {Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step).map((v) => (
                    <g key={v}>
                        <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#eef2f7" />
                        <text x={L - 8} y={y(v) + 3} fontSize="10" textAnchor="end" fill="#94a3b8">{angka(v)}</text>
                    </g>
                ))}

                {BLN.map((b, i) => <text key={b} x={x(i)} y={H - 10} fontSize="11" textAnchor="middle" fill="#475569">{b}</text>)}

                {/* batang tahun berjalan */}
                {tampil.filter((s) => s.batang).map((s) => s.nilai.map((v, i) => {
                    if (!v) return null;
                    const atas = y(v), dasar = T + ih, r = Math.min(7, dasar - atas);
                    const kiri = x(i) - bw / 2;
                    return (
                        <path key={i} fill="url(#batangKini)" d={`M${kiri},${dasar} V${atas + r} Q${kiri},${atas} ${kiri + r},${atas} H${kiri + bw - r} Q${kiri + bw},${atas} ${kiri + bw},${atas + r} V${dasar} Z`} />
                    );
                }))}

                {/* garis tahun lama dan target */}
                {/* garis tahun lama dan target */}
                {tampil.filter((s) => !s.batang).map((s) => (
                    <g key={s.id}>
                        <polyline
                            points={s.nilai.map((v, i) => `${x(i)},${y(v)}`).join(' ')}
                            fill="none"
                            stroke={s.warna}
                            strokeWidth={s.target ? 1.8 : 2.5}
                            strokeDasharray={s.target ? '6 5' : undefined}
                            strokeOpacity={s.target ? 0.75 : 1}
                        />
                        {!s.target && s.nilai.map((v, i) => (
                            <circle key={i} cx={x(i)} cy={y(v)} r="4.5" fill="#fff" stroke={s.warna} strokeWidth="2.5" />
                        ))}
                    </g>
                ))}

                {/* angka tahun berjalan */}
                {!sembunyi[`a${kini.tahun}`] && kini.menit.map((v, i) => v ? (
                    <text key={i} x={x(i)} y={y(v) - 7} fontSize="11" fontWeight="700" textAnchor="middle" fill="#0f172a" stroke="#fff" strokeWidth="3" paintOrder="stroke">{angka(v)}</text>
                ) : null)}

                {/* tooltip: murni CSS, tidak memicu render React */}
                {BLN.map((b, i) => {
                    const lebar = 150, tinggi = 26 + tampil.length * 16;
                    const tx = Math.min(Math.max(x(i) - lebar / 2, L), W - R - lebar);
                    return (
                        <g key={b} className="group">
                            <rect x={L + gw * i} y={T} width={gw} height={ih} fill="transparent" />
                            <g className="pointer-events-none invisible group-hover:visible">
                                <line x1={x(i)} x2={x(i)} y1={T} y2={T + ih} stroke="#cbd5e1" />
                                <rect x={tx} y={T} width={lebar} height={tinggi} rx="10" fill="#0b1a4d" />
                                <text x={tx + 12} y={T + 17} fontSize="11" fontWeight="700" fill="#fff">{b}</text>
                                {tampil.map((s, k) => (
                                    <g key={s.id}>
                                        <circle cx={tx + 15} cy={T + 30 + k * 16} r="3.5" fill={s.warna} />
                                        <text x={tx + 25} y={T + 34 + k * 16} fontSize="10.5" fill="#cbd5e1">{s.nama}</text>
                                        <text x={tx + lebar - 12} y={T + 34 + k * 16} fontSize="10.5" fontWeight="700" textAnchor="end" fill="#fff">{angka(s.nilai[i] || 0)}</text>
                                    </g>
                                ))}
                            </g>
                        </g>
                    );
                })}
            </svg>

            <div className="mt-2 flex flex-wrap justify-center gap-2">
                {seri.map((s) => (
                    <button
                        key={s.id}
                        type="button"
                        aria-pressed={!sembunyi[s.id]}
                        onClick={() => setSembunyi((v) => ({ ...v, [s.id]: !v[s.id] }))}
                        className={`inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 text-[11px] font-semibold text-slate-600 hover:bg-slate-50 ${sembunyi[s.id] ? 'opacity-40' : ''}`}
                    >
                        <i className={s.target ? 'w-4 border-t-2 border-dashed' : 'h-2.5 w-2.5 rounded-full'} style={s.target ? { borderColor: s.warna } : { background: s.warna }} />
                        {s.nama}
                    </button>
                ))}
            </div>
        </div>
    );
});

/* ---------- TAB DOWNTIME: downtime per tahun dan per zona ---------- */

function Downtime({ tahunan, zonaTahun }) {
    const list = (tahunan?.tahunList ?? []).slice(-3);
    const n = list.length;

    return (
        <div className="space-y-8 p-4 sm:p-5">
            {/* 1. downtime per tahun */}
            <section className="[content-visibility:auto] [contain-intrinsic-size:auto_600px]">
                <h3 className="mb-1 text-sm font-bold text-slate-900">Downtime per tahun (menit)</h3>
                <p className="mb-2 text-xs text-slate-400">Garis kuning putus-putus = target. Sel merah = melewati target.</p>

            <GrafikTahunan data={tahunan?.tahunList} />

                <div className="mt-3 overflow-x-auto rounded-2xl border border-slate-100">
                    <table className="w-full min-w-[780px] border-separate border-spacing-0">
                        <thead>
                            <tr>
                                <Th>Tahun</Th>
                                {BLN.map((b) => <Th key={b} className="px-2 text-center">{b}</Th>)}
                                <Th className="text-right">Total</Th>
                            </tr>
                        </thead>
                        <tbody>
                            {/* data aktual */}
                            {list.map((t) => (
                                <tr key={t.tahun}>
                                    <Td className="font-semibold text-slate-700">{t.tahun}</Td>
                                    {t.menit.map((v, i) => (
                                        <Td key={i} className={`px-2 text-center ${v ? 'font-semibold' : 'text-slate-300'} ${t.target?.[i] > 0 && v > t.target[i] ? 'bg-rose-50 !text-rose-600' : ''}`}>{v ? angka(v) : '·'}</Td>
                                    ))}
                                    <Td className="text-right font-bold text-slate-900">{angka(jumlah(t.menit))}</Td>
                                </tr>
                            ))}

                            {/* target */}
                            {list.map((t) => (
                                <tr key={`target-${t.tahun}`} className="bg-amber-50/60">
                                    <Td className="whitespace-nowrap font-semibold text-amber-800">Target {t.tahun}</Td>
                                    {(t.target ?? []).map((v, i) => (
                                        <Td key={i} className="px-2 text-center font-semibold text-amber-700">{v ? angka(v) : '·'}</Td>
                                    ))}
                                    <Td className="text-right font-bold text-amber-800">{angka(jumlah(t.target ?? []))}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            <ParetoSemua data={zonaTahun?.paretoSemua} tahun={zonaTahun?.tahun} />

            {/* 2. downtime per zona (bertumpuk) */}
            <DowntimeZona zonaTahun={zonaTahun} />

            <ParetoPerZona paretoZona={zonaTahun?.paretoZona ?? []} tahun={zonaTahun?.tahun} />
        </div>
    );
}

/* ---------- TAB PER ZONA ---------- */

const TabelHari = React.memo(function TabelHari({ judul, kunci, baris, hari, targetHari }) {
    const idx = Array.from({ length: hari }, (_, i) => i);
    const totalHari = idx.map((i) => baris.reduce((a, b) => a + (b.hari[i] || 0), 0));

    return (
        <div className="max-h-[70vh] overflow-auto rounded-2xl border border-slate-100">
            <table className="w-full border-separate border-spacing-0">
                <thead>
                    <tr>
                        <Th className="sticky left-0 z-10">{judul}</Th>
                        {idx.map((i) => <Th key={i} className="px-1.5 text-center">{i + 1}</Th>)}
                        <Th className="text-right">Total</Th>
                        <Th className="text-right">Frek.</Th>
                    </tr>
                </thead>
                <tbody>
                    {baris.map((b, n) => (
                        <tr key={`${b[kunci]}-${n}`}>
                            <Td className="sticky left-0 z-10 min-w-[170px] max-w-[240px] bg-white font-semibold text-slate-700">{b[kunci]}</Td>
                            {b.hari.map((m, i) => (
                                <Td key={i} className={`px-1.5 text-center ${m ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-300'}`}>{m || '·'}</Td>
                            ))}
                            <Td className="text-right font-bold text-slate-800">{angka(b.total)}</Td>
                            <Td className="text-right">{angka(b.frekuensi)}</Td>
                        </tr>
                    ))}
                    {targetHari && (
                        <tr className="bg-amber-50/60">
                            <Td className="sticky left-0 z-10 bg-amber-50 font-bold text-amber-800">TARGET</Td>
                            {targetHari.map((v, i) => <Td key={i} className="px-1.5 text-center font-semibold text-amber-700">{v}</Td>)}
                            <Td className="text-right font-bold text-amber-800">{angka(jumlah(targetHari))}</Td>
                            <Td />
                        </tr>
                    )}
                    <tr className="bg-slate-50">
                        <Td className="sticky left-0 z-10 bg-slate-50 font-bold text-slate-800">TOTAL</Td>
                        {totalHari.map((m, i) => (
                            <Td key={i} className={`px-1.5 text-center font-semibold ${targetHari && m > targetHari[i] ? 'bg-rose-50 text-rose-600' : 'text-slate-700'}`}>{m || ''}</Td>
                        ))}
                        <Td className="text-right font-bold text-slate-900">{angka(jumlah(totalHari))}</Td>
                        <Td className="text-right font-bold text-slate-900">{angka(baris.reduce((a, b) => a + b.frekuensi, 0))}</Td>
                    </tr>
                </tbody>
            </table>
        </div>
    );
});

function Divisi({ zonaDetail, periode, zonaAwal, urut }) {
    const daftar = urut.filter((k) => zonaDetail?.[k]);
    const [kode, setKode] = useState(() => (zonaAwal && zonaDetail?.[zonaAwal] ? zonaAwal : daftar.find((k) => zonaDetail[k].frekuensi > 0) ?? daftar[0]));

    if (!daftar.length) return <Kosong />;

    const z = zonaDetail[kode];
    const labelHari = Array.from({ length: periode.hari }, (_, i) => String(i + 1));
    const totalHari = labelHari.map((_, i) => z.harian.reduce((a, b) => a + (b.hari[i] || 0), 0));
    const problem = gabungProblem(kode, z.problem, periode.hari);
    const line = gabungLine(kode, z.harian, periode.hari);

    return (
        <div className="space-y-4 p-4 sm:p-5">
            <div className="flex flex-wrap gap-2">
                {daftar.map((k) => (
                    <button key={k} type="button" onClick={() => setKode(k)} className={`cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition ${kode === k ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'}`}>
                        {zonaDetail[k].label}
                        <span className="ml-1.5 font-medium text-slate-400">{angka(zonaDetail[k].menit)} mnt</span>
                    </button>
                ))}
            </div>

            {z.frekuensi === 0 ? (
                <p className="text-xs text-slate-400">Belum ada RRF terverifikasi untuk {z.label} pada {BULAN[periode.bulan - 1]} {periode.tahun}.</p>
            ) : (
                <div>
                    <h3 className="mb-1 text-sm font-bold text-slate-900">Daily problem mesin {z.label} (menit)</h3>
                    <Grafik labels={labelHari} seri={[{ nama: 'Downtime', warna: warnaZona(z.zona), nilai: totalHari }]} garis={[{ nama: 'Target', warna: '#f59e0b', nilai: z.target ? labelHari.map(() => Math.max(...z.target)) : null }]} />
                </div>
            )}

            <TabelHari judul="Line" kunci="line" baris={line} hari={periode.hari} targetHari={z.target} />
            <h3 className="pt-2 text-sm font-bold text-slate-900">Model problem mesin (menit)</h3>
            <TabelHari judul="Problem" kunci="problem" baris={problem} hari={periode.hari} />
        </div>
    );
}

/* ---------- TAB LIST PROBLEM (semua RRF, per bulan atau setahun) ---------- */

function ListProblem({ data, dataTahun, tahun, bulanLabel, mode, onMode }) {
    const [zona, setZona] = useState('semua');
    const sumber = mode === 'tahun' ? dataTahun : data;
    const semua = sumber ?? [];

    const daftarZona = [...new Set(semua.map((a) => a.zona).filter(Boolean))].sort();
    const z = daftarZona.includes(zona) ? zona : 'semua';

    const topZona = (kode) => {
        const grup = {};
        semua.filter((a) => (kode === 'semua' ? a.zona : a.zona === kode)).forEach((a) => {
            const k = `${a.zona}|${String(a.problem).toLowerCase()}`;
            grup[k] ??= { total: 0, kali: 0, utama: a };
            grup[k].total += Number(a.menit) || 0;
            grup[k].kali += 1;
            if (a.menit > grup[k].utama.menit) grup[k].utama = a;
        });

        return Object.values(grup)
            .sort((a, b) => b.total - a.total || b.kali - a.kali)
            .slice(0, 10)
            .map((g, i) => ({ ...g, no: i + 1 }));
    };

    const top = topZona(z);

    return (
        <div>
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-3">
                <div className="flex flex-wrap gap-2">
                {['semua', ...daftarZona].map((k) => (
                    <button key={k} type="button" onClick={() => setZona(k)} className={`cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold ${z === k ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 text-slate-600'}`}>
                        {k === 'semua' ? 'Semua' : `Zona ${k}`}
                    </button>
                ))}
                </div>
                <Toggle nilai={mode} onChange={onMode} opsi={[['bulan', bulanLabel], ['tahun', `Setahun ${tahun}`]]} />
            </div>

            {sumber === undefined ? <Memuat /> : !top.length ? <Kosong /> : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[1100px] border-separate border-spacing-0">
                        <thead>
                            <tr>{['No', 'Problem', 'Total menit', 'Kali', 'Kejadian terlama', 'Cause', 'Counter measure', 'Sparepart', 'Foto', 'Analisa'].map((h) => <Th key={h}>{h}</Th>)}</tr>
                        </thead>
                        <tbody>
                            {top.map(({ utama: a, total, kali, no }) => (
                                <tr key={a.rrf_id} className="align-top hover:bg-blue-50/40">
                                    <Td>{no}</Td>
                                    <Td className="min-w-[170px] font-semibold text-slate-800">
                                        {a.problem}
                                        <span className="block text-[11px] font-normal text-slate-400">Zona {a.zona} · {a.divisi}</span>
                                    </Td>
                                    <Td className="font-bold text-slate-800">{angka(total)}</Td>
                                    <Td>{kali}x</Td>
                                    <Td className="whitespace-nowrap">
                                        {a.tanggal} · {angka(a.menit)} mnt<br />{a.line || '-'}<br />
                                        <Link href={`/mtc/rrf/${a.rrf_id}`} className="font-semibold text-blue-600">{a.rrf_no}</Link>
                                    </Td>
                                    <Td className="min-w-[180px] whitespace-pre-line">{a.root_cause || '-'}</Td>
                                    <Td className="min-w-[200px] whitespace-pre-line">{a.counter_measure || '-'}</Td>
                                    <Td>{a.parts.length ? a.parts.map((p, n) => <div key={n}>{p.part_name} ×{p.qty}</div>) : '-'}</Td>
                                    <Td>
                                        <div className="flex gap-1.5">
                                            {a.photos.slice(0, 2).map((f, n) => (
                                                <a key={n} href={f.url} target="_blank" rel="noreferrer">
                                                    <img src={f.url} alt={f.tipe} loading="lazy" className="h-12 w-12 rounded-lg object-cover" />
                                                </a>
                                            ))}
                                        </div>
                                    </Td>
                                    <Td>
                                        <Link href={`/mtc/laporan/analisa/${a.rrf_id}`} className="whitespace-nowrap font-semibold text-blue-600">{a.ada_analisa ? 'Lihat analisa' : 'Isi analisa'}</Link>
                                        {a.ada_analisa && (
                                            <>
                                                <Link href={`/mtc/laporan/analisa/${a.rrf_id}/report`} className="mt-1 block whitespace-nowrap font-semibold text-indigo-600">Lihat Report</Link>
                                                <a href={`/mtc/laporan/analisa/${a.rrf_id}/export`} className="mt-1 block whitespace-nowrap font-semibold text-emerald-700">Download Excel</a>
                                            </>
                                        )}
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}
/* ---------- REKAP PER BULAN ---------- */

const batasBulat = (v) => {
    if (v <= 0) return 1;
    const x = v * 1.05;
    const p = 10 ** Math.floor(Math.log10(x));
    return [1, 1.2, 1.5, 2, 2.5, 3, 3.5, 4, 5, 6, 8, 10].find((n) => n * p >= x) * p;
};

function Batang({ judul, data, fmt = angka, terbalik = false }) {
    const puncak = batasBulat(Math.max(...data.flatMap((d) => [d.nilai || 0, d.target || 0])));
    const persen = (v) => `${((v || 0) / puncak) * 100}%`;

    return (
        <div className="min-w-0">
            <h4 className="mb-5 text-xs font-semibold text-slate-700">{judul}</h4>
            <div className="flex gap-2">
                <div className="flex h-28 flex-col justify-between text-right text-[9px] leading-none text-slate-400">
                    <span>{fmt(puncak)}</span><span>{fmt(puncak / 2)}</span><span>0</span>
                </div>
                <div className="min-w-0 flex-1">
                    <div className="flex h-28 gap-2 border-b border-slate-200">
                        {data.map((d) => (
                            <div key={d.label} className="relative flex-1">
                                <div className="absolute bottom-0 left-1/2 w-full max-w-[34px] -translate-x-1/2 rounded-t" style={{ height: persen(d.nilai), background: d.warna }} />
                                {d.target > 0 && <div className="absolute inset-x-0 border-t-2 border-dashed border-amber-400" style={{ bottom: persen(d.target) }} title={`Target ${fmt(d.target)}`} />}
                                <span className={`absolute inset-x-0 text-center text-[10px] font-bold ${d.target > 0 && d.nilai > 0 && (terbalik ? d.nilai < d.target : d.nilai > d.target) ? 'text-rose-600' : 'text-slate-800'}`} style={{ bottom: `calc(${persen(d.nilai)} + 3px)` }}>
                                    {d.nilai ? fmt(d.nilai) : '0'}
                                </span>
                            </div>
                        ))}
                    </div>
                    <div className="mt-1 flex gap-2">
                        {data.map((d) => <span key={d.label} className="flex-1 truncate text-center text-[10px] text-slate-500">{d.label}</span>)}
                    </div>
                </div>
            </div>
        </div>
    );
}

function ParetoBulan({ rows, zona }) {
    const [pilih, setPilih] = useState('');

    // sama dengan cara masterProblemMesin mencocokkan nama (abaikan huruf besar/kecil & spasi ganda)
    const rapikan = (s) => String(s || '-').trim().replace(/\s+/g, ' ').toLowerCase();
    const grup = {};
    const ambil = (kodeZona, problem) => {
        const kunci = `${kodeZona}|${rapikan(problem)}`;
        grup[kunci] ??= { kunci, zona: kodeZona, problem: problem || '-', menit: 0, kali: 0 };
        return grup[kunci];
    };

    // 1. semua problem master masuk dulu dengan nilai 0
    zona
        .filter((z) => !pilih || String(z.kode) === pilih)
        .forEach((z) => gabungProblem(String(z.kode), [], 0).forEach((p) => ambil(String(z.kode), p.problem)));

    // 2. isi dari RRF bulan ini (problem di luar master ikut ditambahkan)
    rows
        .filter((r) => !pilih || String(r.zona) === pilih)
        .forEach((r) => {
            const g = ambil(String(r.zona), r.problem);
            g.menit += Number(r.menit) || 0;
            g.kali += 1;
        });

    // paling sering di atas; kalau sama, menit terbesar dulu
    const daftar = Object.values(grup).sort((a, b) => b.kali - a.kali || b.menit - a.menit);
    const totalKali = daftar.reduce((a, p) => a + p.kali, 0);
    const maks = Math.max(daftar[0]?.kali || 0, 1);
    let kumulatif = 0;

    return (
        <div>
            <div className="mb-2 flex flex-wrap items-center justify-between gap-2">
                <h4 className="text-xs font-semibold text-slate-700">Pareto problem (paling sering · menit, kali, kumulatif)</h4>
                <div className="flex flex-wrap gap-1">
                    {[{ kode: '', label: 'Semua' }, ...zona].map((z) => (
                        <button key={z.kode} type="button" onClick={() => setPilih(String(z.kode))} className={`cursor-pointer rounded-lg px-2 py-1 text-[10px] font-semibold ${pilih === String(z.kode) ? 'bg-slate-800 text-white' : 'text-slate-500 hover:bg-slate-100'}`}>{z.label}</button>
                    ))}
                </div>
            </div>

            {!daftar.length && <p className="py-4 text-center text-xs text-slate-400">Tidak ada problem di zona ini.</p>}

            {/* tinggi pas 10 baris, sisanya di-scroll */}
            <ol key={pilih} className="max-h-[236px] space-y-1 overflow-y-auto pr-2">
                {daftar.map((p, i) => {
                    kumulatif += p.kali;
                    const label = zona.find((z) => String(z.kode) === String(p.zona))?.label;

                    return (
                        <li key={p.kunci} className="grid h-5 grid-cols-[24px_minmax(0,2fr)_minmax(0,3fr)_auto] items-center gap-2 text-[11px]" title={`${p.problem}${label ? ` · ${label}` : ''}`}>
                            <span className="text-slate-400">{i + 1}</span>
                            <span className="truncate text-slate-700">
                                {p.problem}
                                {!pilih && <span className="text-slate-400"> · Z{p.zona}</span>}
                            </span>
                            <span className="h-2.5">
                                <span className="block h-full rounded-r" style={{ width: `${(p.kali / maks) * 100}%`, background: warnaZona(p.zona ?? 'lama') }} />
                            </span>
                            <span className="min-w-[88px] whitespace-nowrap text-right tabular-nums text-slate-400">
                                <b className="text-slate-800">{angka(p.menit)}</b> · {p.kali}x · {p.kali ? Math.round((kumulatif / totalKali) * 100) : 0}%
                            </span>
                        </li>
                    );
                })}
            </ol>
        </div>
    );
}

function RekapBulanan({ zonaTahun, mttrMtbf, paretoBulanan }) {
    const zona = zonaTahun?.zona ?? [];
    const bulanAda = BULAN.map((nama, i) => ({ nama, i })).filter(({ i }) => zona.some((z) => Number(z.menit[i]) || Number(z.frekuensi[i])));

    if (!bulanAda.length) return <Kosong />;

    return (
        <div className="divide-y divide-slate-100">
            {bulanAda.map(({ nama, i }) => (
                <section key={nama} className="space-y-5 p-4 sm:p-5">
                    <h3 className="text-sm font-bold text-slate-900">{nama} {zonaTahun.tahun}</h3>
                    <div className="grid gap-6 lg:grid-cols-3">
                        <Batang judul="Downtime per zona (menit)" data={zona.map((z) => ({ label: z.label, nilai: Number(z.menit[i] || 0), target: Number(z.target?.[i] || 0), warna: warnaZona(z.kode) }))} />
                        <Batang
                            judul="MTTR (menit)"
                            fmt={desimal}
                            data={zona.map((z) => {
                                const kali = Number(z.frekuensi[i] || 0);
                                const lantai = mttrMtbf.lantai.find((l) => l.mttr_zona.some((m) => String(m.kode) === String(z.kode)));
                                return {
                                    label: `Zona ${z.kode}`,
                                    nilai: kali ? Number(z.menit[i] || 0) / kali : 0,
                                    target: Number(lantai?.target_mttr?.[i] ?? 0),
                                    warna: warnaZona(z.kode),
                                };
                            })}
                        />
                        <Batang judul="MTBF (menit)" fmt={desimal} terbalik data={mttrMtbf.lantai.flatMap((l, n) =>
                            (l.mtbf_zona.length ? l.mtbf_zona : [l]).map((z) => ({
                                label: z.kode && !z.mttr_zona ? `Zona ${z.kode}` : z.label,
                                nilai: Number(z.mtbf[i] ?? 0),
                                target: Number((z.target_mtbf ?? l.target_mtbf)[i] ?? 0),
                                warna: z.mttr_zona ? WARNA_LANTAI[n % 3] : warnaZona(z.kode),
                            })))} />
                    </div>
                    <ParetoBulan rows={paretoBulanan[i] ?? []} zona={zona} />
                </section>
            ))}
        </div>
    );
}

function WeeklyMttrMtbf({ data }) {
    const [mode, setMode] = useState('kelompok');
    const labels = data[0].minggu.map((w) => `W${w.minggu}`);
    const list = data.map((w) => ({ ...w, label: w.lantai.label }));

    const seri = (metrik) => mode === 'kelompok'
        ? list.map((l, i) => ({
            nama: l.label,
            warna: WARNA_LANTAI[i % 3],
            nilai: l.minggu.map((m) => (m.frekuensi ? m[metrik] : null)),
        }))
        : list.flatMap((l) => l.lantai.zona_list.map((z) => ({
            nama: z.divisi,
            warna: warnaZona(z.kode),
            nilai: l.minggu.map((m) => {
                const f = m.zona_frek[z.kode];
                if (!f) return null;
                return metrik === 'mttr' ? m.zona_mttr[z.kode] : Math.max(0, m.target_mtbf - m.zona_menit[z.kode]) / f;
            }),
        })));

    return (
        <div className="border-b border-slate-100 p-4 sm:p-5">
            <div className="mb-3 flex justify-end">
                <Toggle nilai={mode} onChange={setMode} opsi={[['kelompok', 'Per kelompok'], ['zona', 'Per zona']]} />
            </div>
            <div className="grid gap-4 lg:grid-cols-2">
                <BlokGrafik judul="MTTR per minggu (menit)" ket="Makin rendah makin bagus. Kosong = tidak ada kerusakan.">
                    <GrafikGaris batang labels={labels} seri={[...seri('mttr'), ...seriTarget(list, (l) => l.minggu.map(() => l.setting.target_mttr))]} />
                </BlokGrafik>
                <BlokGrafik judul="MTBF per minggu (menit)" ket="Makin tinggi makin bagus. Kosong = tidak ada kerusakan.">
                    <GrafikGaris batang labels={labels} seri={[...seri('mtbf'), ...seriTarget(list, (l) => l.minggu.map((m) => m.target_mtbf))]} />
                </BlokGrafik>
            </div>
        </div>
    );
}

function WeeklyTab({ data, periode, bisaEdit, peran, kategori }) {
    const [pilih, setPilih] = useState(data.weekly[0].periode.lantai);

    return (
        <>
            <WeeklyMingguan data={data.weeklyMingguan} periode={periode} />
            <WeeklyMttrMtbf data={data.weekly} />

            <div className="px-4 pt-4 print:hidden">
                <p className="mb-2 text-xs font-bold text-slate-800">Rincian {BULAN[periode.bulan - 1]} per kelompok zona</p>
                <Toggle nilai={pilih} onChange={setPilih} opsi={data.weekly.map((w) => [w.periode.lantai, w.lantai.label])} />
            </div>
            {data.weekly.map((w) => (
                <div key={w.periode.lantai} className={w.periode.lantai === pilih ? '' : 'hidden print:block'}>
                    <h2 className="px-5 pt-3 text-sm font-bold text-slate-900">{w.lantai.label}</h2>
                    <MtcWeeklyPanel laporan={w} bisaEdit={bisaEdit} peran={peran} kategori={kategori} />
                </div>
            ))}
        </>
    );
}

const MENU_UNDUH_EXCEL = [
    ['reduce_pareto', 'Reduce Pareto Problem Mesin'],
    ['downtime_sc2', 'Down Time Mesin SC2'],
    ['resume_downtime', 'Resume Downtime Tahunan'],
    ['weekly_1', 'Weekly Efisiensi Lantai 1'],
    ['weekly_2', 'Weekly Efisiensi Lantai 2'],
];

function MenuUnduh({ onPilih }) {
    const [buka, setBuka] = useState(false);

    return (
        <div className="relative">
            <button type="button" onClick={() => setBuka(!buka)} className={tombolRingan}>
                <Download className="h-4 w-4" /> Unduh <ChevronDown className="h-3.5 w-3.5" />
            </button>
            {buka && (
                <>
                    <div className="fixed inset-0 z-30" onClick={() => setBuka(false)} />
                    <div className="absolute right-0 z-40 mt-2 w-72 rounded-xl border border-slate-200 bg-white p-1.5 shadow-lg">
                        <p className="px-3 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-slate-400">Export Excel</p>
                        {MENU_UNDUH_EXCEL.map(([k, l]) => (
                            <button
                                key={k}
                                type="button"
                                onClick={() => { setBuka(false); onPilih(k); }}
                                className="flex w-full cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700"
                            >
                                <FileSpreadsheet className="h-3.5 w-3.5 shrink-0 text-emerald-600" />
                                <span>{l}</span>
                            </button>
                        ))}
                        <div className="my-1 border-t border-slate-100" />
                        <button
                            type="button"
                            onClick={() => { setBuka(false); onPilih('weekly_pdf'); }}
                            className="flex w-full cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50"
                        >
                            <Printer className="h-3.5 w-3.5 shrink-0 text-slate-500" />
                            <span>Weekly report (cetak / PDF)</span>
                        </button>
                        <button
                            type="button"
                            onClick={() => { setBuka(false); onPilih('semua'); }}
                            className="flex w-full cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-left text-xs font-semibold text-blue-700 hover:bg-blue-50"
                        >
                            <Download className="h-3.5 w-3.5 shrink-0" />
                            <span>Unduh semua Excel</span>
                        </button>
                    </div>
                </>
            )}
        </div>
    );
}

function TargetTotal({ tahun, nilai }) {
    const [isi, setIsi] = useState(nilai ?? '');

    return (
        <span className="inline-flex items-center gap-1.5 text-xs text-slate-600">
            Target {tahun}/bulan
            <input type="number" min="1" value={isi} onChange={(e) => setIsi(e.target.value)} className={`${selectCls} w-24`} />
            <button type="button" className={tombol} onClick={() => router.post('/mtc/laporan/target-total', { tahun, target: isi }, { preserveScroll: true, preserveState: true })}>
                Simpan
            </button>
        </span>
    );
}

/* ---------- HALAMAN ---------- */

export default function Index({
    laporan,
    zonaTahun,
    mtbfBulan,
    mttrMtbf,
    weekly,
    weeklyTahunan,
    weeklyMingguan,
    listProblemTahun,
    paretoBulanan,
    filters,
    lantaiOptions = [],
    kategori = [],
    peran,
    bisaEdit,
    targetBaris
}) {
    const [tab, setTab] = useState(() => {
        if (typeof window === 'undefined') return 'downtime';

        const t = new URLSearchParams(window.location.search).get('tab');

        if (t === 'activity' || t === 'listproblem') return 'list';
        if (t === 'ringkasan') return 'downtime';

        return TABS.some(([k]) => k === t) ? t : 'downtime';
    });

    // zona yang dipilih dari kartu ringkas -> dibuka di tab "Harian per zona"
    const [zonaPilih, setZonaPilih] = useState('');

    // List problem: 'bulan' = bulan terpilih, 'tahun' = setahun
    const [listMode, setListMode] = useState(() =>
        typeof window !== 'undefined' && new URLSearchParams(window.location.search).get('mode') === 'tahun' ? 'tahun' : 'bulan');

    // ingat posisi terakhir untuk tombol kembali di Analisa dan Report
    useEffect(() => {
        sessionStorage.setItem('laporanKembali', `/mtc/laporan?${new URLSearchParams({ ...filters, tab, mode: listMode })}`);
    }, [filters, tab, listMode]);

    // Kartu ringkasan: 'bulan' = bulan terpilih, 'tahun' = setahun
    const [rentang, setRentang] = useState('bulan');

    const [menuAtur, setMenuAtur] = useState(false);
    const [atur, setAtur] = useState(null);
    const [bukaTarget, setBukaTarget] = useState(false);
    const { periode, ringkasan, perZona, zonaDetail, listProblem = [], tahunan } = laporan;
    const ubah = (patch) => router.get('/mtc/laporan', { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

    // ---- data tab MTTR, Weekly, dan List setahun dimuat saat dibutuhkan (server tidak menghitungnya di awal) ----
    const kunciBulan = `${filters.tahun}-${filters.bulan}`;

    const dataMttr = useTerakhir(mttrMtbf, `${filters.tahun}`);
    const dataWeekly = useTerakhir(
        weekly === undefined ? undefined : { weekly, weeklyTahunan, weeklyMingguan },
        kunciBulan,
    );
    // list setahun tidak bergantung bulan, jadi kuncinya cukup tahun
    const dataListTahun = useTerakhir(listProblemTahun, `${filters.tahun}`);

    const dataPareto = useTerakhir(paretoBulanan, `${filters.tahun}`);
    const perluBulanan = tab === 'bulanan' && (mttrMtbf === undefined || paretoBulanan === undefined);

    const perluMttr = (tab === 'mttr' && mttrMtbf === undefined) || (rentang === 'tahun' && dataMttr === undefined);
    const perluWeekly = (tab === 'weekly' || tab === 'weeklythn' || menuAtur) && weekly === undefined;
    const perluList = tab === 'list' && listMode === 'tahun' && dataListTahun === undefined;
    const [cetak, setCetak] = useState(false);
    const weeklySiap = dataWeekly !== undefined;

    useEffect(() => {
        if (!cetak || tab !== 'weekly' || !weeklySiap) return undefined;
        const t = setTimeout(() => { setCetak(false); window.print(); }, 1500);
        return () => clearTimeout(t);
    }, [cetak, tab, weeklySiap]);

    const unduhUrl = (jenis) => {
        const params = { tahun: filters.tahun, bulan: filters.bulan };
        if (jenis === 'weekly_1') {
            return `/mtc/laporan/export?${new URLSearchParams({ ...params, jenis: 'weekly', lantai: 1 })}`;
        }
        if (jenis === 'weekly_2') {
            return `/mtc/laporan/export?${new URLSearchParams({ ...params, jenis: 'weekly', lantai: 2 })}`;
        }
        return `/mtc/laporan/export?${new URLSearchParams({ ...params, jenis })}`;
    };

    const picuUnduh = (url) => {
        const a = document.createElement('a');
        a.href = url;
        a.download = '';
        a.click();
    };

    const unduh = (pilihan) => {
        if (pilihan === 'weekly_pdf') {
            setTab('weekly');
            setCetak(true);
            return;
        }
        if (pilihan === 'semua') {
            MENU_UNDUH_EXCEL.forEach(([k], idx) => {
                setTimeout(() => picuUnduh(unduhUrl(k)), idx * 450);
            });
            return;
        }
        picuUnduh(unduhUrl(pilihan));
    };

    useEffect(() => {
        if (!perluMttr && !perluWeekly && !perluList && !perluBulanan) return undefined;

        const only = [
            ...(perluBulanan || perluMttr ? ['mttrMtbf'] : []),
            ...(perluBulanan ? ['paretoBulanan'] : []),
            ...(perluWeekly ? ['weekly', 'weeklyTahunan', 'weeklyMingguan'] : []),
            ...(perluList ? ['listProblemTahun'] : []),
        ];

        // jeda singkat: kalau halaman sedang dikirim ulang berturut-turut (mis. simpan catatan), cukup minta sekali
        const t = setTimeout(() => router.reload({ only, preserveState: true, preserveScroll: true }), 150);

        return () => clearTimeout(t);
    }, [perluMttr, perluWeekly, perluList, perluBulanan, filters.tahun, filters.bulan]);

    const bukaZona = (kode) => {
        setZonaPilih(kode);
        setTab('divisi');
    };

    // ---- data kartu ringkasan: bulan terpilih atau setahun ----
    const tahunIni = (tahunan?.tahunList ?? []).find((t) => Number(t.tahun) === Number(periode.tahun));
    const mm = dataMttr?.total;

    let kartu;
    let chipZona;

    if (rentang === 'tahun') {
        const menit = tahunIni ? jumlah(tahunIni.menit) : 0;
        const kali = tahunIni ? jumlah(tahunIni.frekuensi) : 0;
        let mtbfTahun = null;

        if (mm) {
            const bln = mm.mtbf.map((v, i) => (v != null ? i : -1)).filter((i) => i >= 0);
            const target = bln.reduce((a, i) => a + Number(mm.target_mtbf[i] || 0), 0);
            const down = bln.reduce((a, i) => a + Number(mm.downtime[i] || 0), 0);
            const frek = bln.reduce((a, i) => a + Number(mm.frekuensi[i] || 0), 0);

            mtbfTahun = bln.length ? Math.max(0, target - down) / Math.max(1, frek) : null;
        }

        kartu = [
            ['Total downtime', angka(menit), 'menit'],
            ['Kejadian', angka(kali), 'kali'],
            ['MTTR (rata-rata perbaikan)', kali ? desimal(menit / kali) : '-', 'menit'],
            ['MTBF (rata-rata antar kerusakan)', mtbfTahun == null ? '-' : desimal(mtbfTahun), 'menit'],
        ];
        chipZona = (zonaTahun?.zona ?? [])
            .filter((z) => z.kode !== 'lama')
            .map((z) => ({ kode: z.kode, label: z.label, menit: jumlah(z.menit), frek: jumlah(z.frekuensi) }));
    } else {
        kartu = [
            ['Total downtime', angka(ringkasan.menit), 'menit'],
            ['Kejadian', angka(ringkasan.frekuensi), 'kali'],
            ['MTTR (rata-rata perbaikan)', desimal(ringkasan.rata_menit), 'menit'],
            ['MTBF (rata-rata antar kerusakan)', mtbfBulan == null ? '-' : desimal(mtbfBulan), 'menit'],
            ['Mesin bermasalah', angka(ringkasan.mesin), 'unit'],
        ];
        chipZona = perZona.map((z) => ({ kode: z.zona, label: z.label, menit: z.menit, frek: z.frekuensi }));
    }

    return (
        <ProduksiLayout judul="Laporan Problem Mesin" tampilNotifikasi={false}>
            <Head title="Laporan Problem Mesin" />

            <div className="space-y-4 pb-2">
                <section className={`${card} flex flex-wrap items-center justify-between gap-3 px-4 py-3 sm:px-5`}>
                    <div className="flex items-center gap-3">
                        <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-md shadow-blue-500/30">
                            <BarChart3 className="h-5 w-5" />
                        </div>
                        <div>
                            <h1 className="text-base font-bold tracking-tight text-slate-900">Laporan Problem Mesin</h1>
                            <p className="text-xs text-slate-500">Dari RRF terverifikasi</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-1.5 print:hidden">
                        <select className={selectCls} value={filters.bulan} onChange={(e) => ubah({ bulan: e.target.value })} aria-label="Bulan">
                            {BULAN.map((b, i) => <option key={b} value={i + 1}>{b}</option>)}
                        </select>
                        <input type="number" className={`${selectCls} w-24`} value={filters.tahun} min="2020" max="2100" onChange={(e) => e.target.value.length === 4 && ubah({ tahun: e.target.value })} aria-label="Tahun" />

                        <span className="mx-1 hidden h-6 w-px bg-slate-200 sm:block" />

                        <MenuAtur
                            buka={menuAtur}
                            onToggle={() => setMenuAtur((v) => !v)}
                            daftar={dataWeekly?.weekly}
                            onPilih={(k) => { setMenuAtur(false); setAtur(k); }}
                            onTarget={() => { setMenuAtur(false); setBukaTarget(true); }}
                            tahun={filters.tahun}
                            nilai={zonaTahun?.total?.target?.[0]}
                            bisaEdit={bisaEdit}
                        />
                        <Link href="/mtc/laporan/history-mesin" className={tombolRingan}>
                            <History className="h-4 w-4" /> Riwayat mesin
                        </Link>
                        <Link href={`/mtc/laporan/activity?tahun=${filters.tahun}`} className={tombolRingan}>
                            <FileSpreadsheet className="h-4 w-4" /> Activity perbaikan
                        </Link>
                        <MenuUnduh onPilih={unduh} />
                    </div>
                </section>

                {ringkasan.tanpa_zona > 0 && (
                    <div className="flex items-center gap-2.5 rounded-xl border border-amber-200 bg-amber-50 px-3 py-2 text-xs text-amber-800">
                        <AlertTriangle className="h-4 w-4 shrink-0" />
                        <p>{ringkasan.tanpa_zona} RRF belum punya zona. Cek menu Zona &amp; Mesin.</p>
                    </div>
                )}

                <Ringkasan
                    opsi={[['bulan', BULAN[periode.bulan - 1]], ['tahun', `Setahun ${periode.tahun}`]]}
                    rentang={rentang}
                    onRentang={setRentang}
                    data={kartu}
                    zona={chipZona}
                    onZona={bukaZona}
                />

                <section className={`${card} overflow-hidden`}>
                    <div className="flex flex-wrap gap-1 border-b border-slate-100 px-3 pt-3">
                        {TABS.map(([k, label]) => (
                            <button key={k} type="button" onClick={() => setTab(k)} className={`cursor-pointer rounded-t-lg px-4 py-2.5 text-xs font-semibold transition ${tab === k ? 'border-b-2 border-blue-600 text-blue-700' : 'text-slate-500 hover:text-slate-800'}`}>{label}</button>
                        ))}
                    </div>

                    {tab === 'downtime' && <Downtime tahunan={tahunan} zonaTahun={zonaTahun} />}

                    {tab === 'bulanan' && (
                        dataMttr === undefined || dataPareto === undefined
                            ? <Memuat />
                            : <RekapBulanan zonaTahun={zonaTahun} mttrMtbf={dataMttr} paretoBulanan={dataPareto} />
                    )}

                    {tab === 'mttr' && (
                        <div className="p-4 sm:p-5">
                            {dataMttr === undefined ? <Memuat /> : <MttrMtbf data={dataMttr} tahun={periode.tahun} />}
                        </div>
                    )}

                    {tab === 'weeklythn' && (
                        dataWeekly === undefined ? <Memuat /> : <WeeklyTahunan data={dataWeekly.weeklyTahunan} />
                    )}

                    {tab === 'weekly' && (
                        dataWeekly === undefined
                            ? <Memuat />
                            : <WeeklyTab data={dataWeekly} periode={periode} bisaEdit={bisaEdit} peran={peran} kategori={kategori} />
                    )}

                    {tab === 'divisi' && (
                        <Divisi
                            key={`${filters.tahun}-${filters.bulan}-${zonaPilih}`}
                            zonaDetail={zonaDetail}
                            periode={periode}
                            zonaAwal={zonaPilih}
                            urut={perZona.filter((z) => z.zona !== '-').map((z) => z.zona)}
                        />
                    )}

                    {tab === 'list' && (
                        <ListProblem
                            data={listProblem}
                            dataTahun={dataListTahun}
                            tahun={periode.tahun}
                            bulanLabel={BULAN[periode.bulan - 1]}
                            mode={listMode}
                            onMode={setListMode}
                        />
                    )}
                </section>
            </div>
            {atur && dataWeekly?.weekly?.filter((w) => w.periode.lantai === atur).map((w) => (
                <Pengaturan key={`${w.periode.tahun}-${w.periode.bulan}-${atur}`} laporan={w} onTutup={() => setAtur(null)} />
            ))}
            {bukaTarget && (
                <TargetPopup filters={filters} baris={targetBaris} bisaEdit={bisaEdit} onTutup={() => setBukaTarget(false)} />
            )}
        </ProduksiLayout>
    );
}