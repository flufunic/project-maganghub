import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BarChart3, Clock3, FileSpreadsheet, Gauge, Search, Target as TargetIcon, Wrench } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';
import MtcWeeklyPanel from '../../../Components/MtcWeeklyPanel';
import { Grafik, angka, desimal } from '../../../Components/GrafikMtc';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const selectCls = 'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10';
const tombol = 'inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700';

const TABS = [
    ['downtime', 'Downtime'],
    ['mttr', 'MTTR & MTBF'],
    ['weekly', 'Weekly'],
    ['divisi', 'Per zona'],
    ['list', 'List problem'],
];

/** Warna segmen per zona (Zona 3 dan 4 dibedakan). */
const WARNA_ZONA = { '1': '#2563eb', '2': '#10b981', '3': '#8b5cf6', '4': '#ec4899', '5': '#06b6d4', lama: '#94a3b8' };
const warnaZona = (kode) => WARNA_ZONA[String(kode)] ?? '#94a3b8';

/** Warna per lantai & target untuk grafik tab Weekly. */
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

function Ringkas({ label, nilai, satuan, icon: Icon, tone }) {
    return (
        <div className={`${card} flex items-start justify-between gap-3 p-4`}>
            <div>
                <p className="text-xs font-medium text-slate-500">{label}</p>
                <p className="mt-1.5 text-2xl font-bold tracking-tight text-slate-900">
                    {nilai}
                    <span className="ml-1 text-sm font-semibold text-slate-400">{satuan}</span>
                </p>
            </div>
            <span className={`flex h-10 w-10 items-center justify-center rounded-xl ${tone}`}><Icon className="h-5 w-5" /></span>
        </div>
    );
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

/* ---------- GRAFIK BATANG BERTUMPUK PER ZONA ---------- */

function ChartZona({ zona, metrik, target }) {
    const W = 760, H = 310, L = 50, R = 14, T = 24, B = 30;
    const iw = W - L - R;
    const ih = H - T - B;

    const total = BLN.map((_, i) => zona.reduce((a, z) => a + Number(z[metrik][i] || 0), 0));
    const maks = Math.max(...total, ...(target ?? [0]), 1);
    const step = langkahBulat(maks / 4);
    const puncak = step * Math.ceil(maks / step);
    const ticks = Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step);

    const y = (v) => T + ih - (v / puncak) * ih;
    const gw = iw / 12;
    const bw = Math.min(gw * 0.62, 38);
    const x = (i) => L + gw * i + gw / 2;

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
                const lewat = target && target[i] > 0 && total[i] > target[i];

                return (
                    <g key={b}>
                        {zona.map((z) => {
                            const v = Number(z[metrik][i] || 0);

                            if (!v) return null;

                            const atas = y(acc + v);
                            const tinggi = Math.max(y(acc) - atas, 1.5);

                            acc += v;

                            return (
                                <rect key={z.kode} x={x(i) - bw / 2} y={atas} width={bw} height={tinggi} fill={warnaZona(z.kode)} stroke="#fff" strokeWidth="0.8">
                                    <title>{`${z.label}: ${angka(v)} ${metrik === 'menit' ? 'menit' : 'kali'}`}</title>
                                </rect>
                            );
                        })}
                        {total[i] > 0 && (
                            <text x={x(i)} y={y(total[i]) - 5} fontSize="9.5" fontWeight="700" textAnchor="middle" fill={lewat ? '#e11d48' : '#1e293b'}>{angka(total[i])}</text>
                        )}
                        <text x={x(i)} y={T + ih + 16} fontSize="10" textAnchor="middle" fill="#475569">{b}</text>
                    </g>
                );
            })}

            {target && (
                <g>
                    <polyline points={target.map((v, i) => `${x(i)},${y(v)}`).join(' ')} fill="none" stroke="#f59e0b" strokeWidth="2" strokeDasharray="6 5" strokeLinejoin="round" />
                    {target.map((v, i) => <circle key={i} cx={x(i)} cy={y(v)} r="2.5" fill="#fff" stroke="#f59e0b" strokeWidth="1.5" />)}
                </g>
            )}
        </svg>
    );
}

/* ---------- PARETO SATU ZONA (batang + garis kumulatif) ---------- */

const potong = (s, n = 20) => (s.length > n ? `${s.slice(0, n - 1)}…` : s);

function ParetoChart({ data, metrik, warna, label }) {
    const W = 780, H = 340, L = 52, R = 46, T = 26, B = 110;
    const iw = W - L - R;
    const ih = H - T - B;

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

                {data.map((p, i) => (
                    <g key={`${p.problem}-${i}`}>
                        <rect x={x(i) - bw / 2} y={y(total[i])} width={bw} height={Math.max(y(0) - y(total[i]), 1.5)} rx="3" fill={warna}>
                            <title>{`${p.problem}: ${angka(total[i])} ${metrik === 'menit' ? 'menit' : 'kali'}`}</title>
                        </rect>

                        <text x={x(i)} y={y(total[i]) - 5} fontSize="9.5" fontWeight="700" textAnchor="middle" fill="#1e293b">{angka(total[i])}</text>

                        <text x={x(i)} y={T + ih + 14} fontSize="10" textAnchor="end" fill="#475569" transform={`rotate(-35 ${x(i)} ${T + ih + 14})`}>
                            {potong(p.problem)}
                            <title>{p.problem}</title>
                        </text>
                    </g>
                ))}

                <polyline points={garis} fill="none" stroke="#f59e0b" strokeWidth="2" strokeLinejoin="round" />
                {data.map((p, i) => (
                    <g key={i}>
                        <circle cx={x(i)} cy={yPersen(Number(p.kumulatif) || 0)} r="3" fill="#fff" stroke="#f59e0b" strokeWidth="1.8" />
                        <text x={x(i)} y={yPersen(Number(p.kumulatif) || 0) - 7} fontSize="9" fontWeight="600" textAnchor="middle" fill="#b45309">{p.kumulatif}%</text>
                    </g>
                ))}
            </svg>

            <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1.5 text-[11px] text-slate-600">
                <span className="inline-flex items-center gap-1.5"><i className="h-2.5 w-2.5 rounded-sm" style={{ background: warna }} /> {metrik === 'menit' ? 'Downtime (menit)' : 'Frekuensi (kali)'}</span>
                <span className="inline-flex items-center gap-1.5"><i className="h-0.5 w-4 bg-amber-500" /> Kumulatif (%)</span>
            </div>
        </div>
    );
}

/* ---------- PARETO 10 TERATAS, MASING-MASING ZONA ---------- */

function ParetoPerZona({ paretoZona, tahun }) {
    const [metrik, setMetrik] = useState('menit');
    const [kode, setKode] = useState(() => (paretoZona.find((z) => z.total_frekuensi > 0) ?? paretoZona[0])?.kode);

    if (!paretoZona?.length) return <Kosong>Data pareto belum tersedia.</Kosong>;

    const z = paretoZona.find((p) => p.kode === kode) ?? paretoZona[0];
    const data = z[metrik] ?? [];

    return (
        <section>
            <div className="mb-3 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="text-sm font-bold text-slate-900">Pareto problem 10 teratas per zona · Setahun {tahun}</h3>
                    <p className="mt-0.5 text-xs text-slate-400">Tiap zona punya 10 besarnya sendiri, dihitung dari seluruh RRF terverifikasi Januari - Desember, tidak terpengaruh filter bulan.</p>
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

function DowntimeZona({ zonaTahun }) {
    const [metrik, setMetrik] = useState('menit');

    if (!zonaTahun?.zona?.length) return <Kosong>Data zona belum tersedia.</Kosong>;

    const { zona, total, tahun, target_default: def } = zonaTahun;
    const target = metrik === 'menit' ? total.target : null;
    const satuan = metrik === 'menit' ? 'menit' : 'kali';

    return (
        <section>
            <div className="mb-2 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 className="text-sm font-bold text-slate-900">Downtime per zona {tahun} ({satuan})</h3>
                    <p className="mt-0.5 text-xs text-slate-400">
                        Satu batang = satu bulan, warna = zona (Zona 3 dan Zona 4 terpisah). Garis kuning = total target zona, angka merah = bulan yang melewati target.
                        {metrik === 'menit' && <> Zona tanpa target di menu Target Repair memakai default {def} menit/hari.</>}
                    </p>
                </div>
                <Toggle nilai={metrik} onChange={setMetrik} opsi={[['menit', 'Menit'], ['frekuensi', 'Frekuensi']]} />
            </div>

            <ChartZona zona={zona} metrik={metrik} target={target} />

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
                        {metrik === 'menit' && (
                            <tr className="bg-amber-50/60">
                                <Td className="font-bold text-amber-800">TARGET</Td>
                                {total.target.map((v, i) => <Td key={i} className="px-2 text-center font-semibold text-amber-700">{v ? angka(v) : '·'}</Td>)}
                                <Td className="text-right font-bold text-amber-800">{angka(jumlah(total.target))}</Td>
                            </tr>
                        )}
                    </tbody>
                </table>
            </div>
        </section>
    );
}

/* ---------- TAB MTTR & MTBF ---------- */

function MttrMtbf({ data, tahun }) {
    if (!data) return <Kosong>Data MTTR dan MTBF belum tersedia.</Kosong>;

    const nol = (a) => a.map((v) => v ?? 0);
    const warnaLantai = ['#94a3b8', '#10b981', '#f97316'];

    const Blok = ({ judul, ket, seri, garis }) => (
        <div className="rounded-2xl border border-slate-100 p-3">
            <h4 className="text-sm font-bold text-slate-900">{judul}</h4>
            <p className="mb-1 text-[11px] text-slate-400">{ket}</p>
            <Grafik labels={BLN} seri={seri} garis={garis} fmt={desimal} />
        </div>
    );

    return (
        <section>
            <h3 className="mb-2 text-sm font-bold text-slate-900">MTTR &amp; MTBF {tahun}</h3>

            <div className="grid gap-4 lg:grid-cols-2">
                <Blok
                    judul="MTTR (menit / kejadian)"
                    ket="Batang = semua lantai, garis = per lantai, kuning = target MTTR (diatur di tab Weekly)."
                    seri={[{ nama: 'MTTR semua lantai', warna: '#8b5cf6', nilai: nol(data.total.mttr) }]}
                    garis={[
                        ...data.lantai.map((l, i) => ({ nama: l.label, warna: warnaLantai[i % 3], nilai: nol(l.mttr), solid: true })),
                        { nama: 'Target MTTR', warna: '#f59e0b', nilai: data.total.target_mttr },
                    ]}
                />
                <Blok
                    judul="MTBF (jam / kejadian)"
                    ket="MTBF = (mesin x hari kerja x waktu normal - downtime) / frekuensi. Bulan tanpa kejadian tampil 0."
                    seri={[{ nama: 'MTBF semua lantai', warna: '#06b6d4', nilai: nol(data.total.mtbf) }]}
                    garis={data.lantai.map((l, i) => ({ nama: l.label, warna: warnaLantai[i % 3], nilai: nol(l.mtbf), solid: true }))}
                />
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
                        {[
                            ['Downtime (menit)', data.total.downtime, angka, null],
                            ['Frekuensi (kali)', data.total.frekuensi, angka, null],
                            ['MTTR (menit)', data.total.mttr, desimal, data.total.target_mttr],
                            ['MTBF (jam)', data.total.mtbf, desimal, null],
                        ].map(([label, arr, fmt, tgt]) => (
                            <tr key={label} className="hover:bg-blue-50/40">
                                <Td className="whitespace-nowrap font-semibold text-slate-700">{label}</Td>
                                {arr.map((v, i) => {
                                    const lewat = tgt && v != null && tgt[i] > 0 && v > tgt[i];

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

/* ---------- TAB WEEKLY: GRAFIK GARIS (multi lantai) ---------- */

/** Grafik garis banyak seri. nilai null = putus. `labels` bebas (12 bulan atau W1..W5). */
function GrafikGaris({ seri, labels = BLN, fmt = desimal, batasAtas = null }) {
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

    const y = (v) => T + ih - ((v - lo) / (hi - lo)) * ih;
    const x = (i) => L + (n > 1 ? (iw / (n - 1)) * i : iw / 2);
    const ticks = Array.from({ length: 5 }, (_, i) => lo + ((hi - lo) * i) / 4);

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

                {seri.map((s) => (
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
                ))}
            </svg>

            <div className="mt-1 flex flex-wrap gap-x-4 gap-y-1.5 text-[11px] text-slate-600">
                {seri.map((s) => (
                    <span key={s.nama} className="inline-flex items-center gap-1.5">
                        <i className="h-0.5 w-4" style={{ background: s.warna }} /> {s.nama}
                    </span>
                ))}
            </div>
        </div>
    );
}

/** Garis target: satu garis kalau semua lantai sama, kalau beda satu garis per lantai. */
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

/* ---------- WEEKLY TAHUNAN: semua lantai sekaligus ---------- */

function WeeklyTahunan({ data }) {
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
        <section className="border-b border-slate-100 p-4 sm:p-5">
            <h3 className="mb-0.5 text-sm font-bold text-slate-900">Grafik tahunan {tahun} · {data.map((l) => l.label).join(' & ')}</h3>
            <p className="mb-3 text-xs text-slate-400">
                Semua lantai tampil sekaligus. Target diambil dari Pengaturan weekly tiap bulan. Bulan tanpa RRF terverifikasi tidak digambar.
            </p>

            <div className="grid gap-4 lg:grid-cols-2">
                <BlokGrafik judul="Efisiensi mesin (%)" ket="Garis kuning putus-putus = target.">
                    <GrafikGaris batasAtas={100} seri={grafik('eff_mesin', 'target_eff_mesin')} />
                </BlokGrafik>
                <BlokGrafik judul="Efisiensi waktu (%)" ket="Garis kuning putus-putus = target.">
                    <GrafikGaris batasAtas={100} seri={grafik('eff_waktu', 'target_eff_waktu')} />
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

/* ---------- WEEKLY MINGGUAN: W1..W5 bulan terpilih, semua lantai ---------- */

function WeeklyMingguan({ data, periode }) {
    if (!Array.isArray(data) || !data.length || !data[0].minggu.length) return null;

    const labels = data[0].minggu.map((w) => `W${w.minggu}`);

    const grafik = (kunci, kunciTarget) => [
        ...data.map((l, i) => ({ nama: l.label, warna: WARNA_LANTAI[i % 3], nilai: l.minggu.map((w) => w[kunci]) })),
        ...seriTarget(data.map((l) => ({ ...l, t: labels.map(() => l[kunciTarget]) })), (l) => l.t),
    ];

    return (
        <section className="border-b border-slate-100 p-4 sm:p-5">
            <h3 className="mb-0.5 text-sm font-bold text-slate-900">Grafik mingguan · {BULAN[periode.bulan - 1]} {periode.tahun}</h3>
            <p className="mb-3 text-xs text-slate-400">
                W1 = tgl 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-28, W5 = 29 dst. Semua lantai tampil sekaligus.
            </p>

            <div className="grid gap-4 lg:grid-cols-2">
                <BlokGrafik judul="Efisiensi mesin (%)" ket="Garis kuning putus-putus = target.">
                    <GrafikGaris labels={labels} batasAtas={100} seri={grafik('eff_mesin', 'target_eff_mesin')} />
                </BlokGrafik>
                <BlokGrafik judul="Efisiensi waktu (%)" ket="Garis kuning putus-putus = target.">
                    <GrafikGaris labels={labels} batasAtas={100} seri={grafik('eff_waktu', 'target_eff_waktu')} />
                </BlokGrafik>
            </div>
        </section>
    );
}

/* ---------- TAB DOWNTIME: downtime per tahun, per zona, pareto per zona ---------- */

function Downtime({ laporan }) {
    const { tahunan, zonaTahun } = laporan;

    const list = tahunan?.tahunList ?? [];
    const n = list.length;

    return (
        <div className="space-y-8 p-4 sm:p-5">
            {/* 1. downtime per tahun */}
            <section>
                <h3 className="mb-1 text-sm font-bold text-slate-900">Downtime per tahun (menit)</h3>
                <p className="mb-2 text-xs text-slate-400">Batang biru = tahun terpilih, garis = tahun sebelumnya, garis kuning putus-putus = target, sel merah di tabel = melewati target.</p>

                {n > 0 && (
                    <Grafik
                        labels={BLN}
                        seri={[{ nama: `${list[n - 1].tahun}`, warna: '#2563eb', nilai: list[n - 1].menit }]}
                        garis={[
                            ...list.slice(0, -1).map((t, i) => ({ nama: `${t.tahun}`, warna: ['#94a3b8', '#10b981', '#8b5cf6'][(n - 2 - i) % 3], nilai: t.menit, solid: true })),
                            { nama: `Target ${list[n - 1].tahun}`, warna: '#f59e0b', nilai: list[n - 1].target },
                        ]}
                    />
                )}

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
                            {list.map((t) => (
                                <tr key={t.tahun}>
                                    <Td className="font-semibold text-slate-700">{t.tahun}</Td>
                                    {t.menit.map((v, i) => (
                                        <Td key={i} className={`px-2 text-center ${v ? 'font-semibold' : 'text-slate-300'} ${t.target && t.target[i] > 0 && v > t.target[i] ? 'bg-rose-50 !text-rose-600' : ''}`}>{v ? angka(v) : '·'}</Td>
                                    ))}
                                    <Td className="text-right font-bold text-slate-900">{angka(jumlah(t.menit))}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </section>

            {/* 2. downtime per zona (bertumpuk) */}
            <DowntimeZona zonaTahun={zonaTahun} />

            {/* 3. pareto 10 teratas, masing-masing zona */}
            <ParetoPerZona paretoZona={zonaTahun?.paretoZona ?? []} tahun={zonaTahun?.tahun ?? laporan.periode.tahun} />
        </div>
    );
}

/* ---------- TAB PER ZONA ---------- */

function TabelHari({ judul, kunci, baris, hari, targetHari }) {
    const idx = Array.from({ length: hari }, (_, i) => i);
    const totalHari = idx.map((i) => baris.reduce((a, b) => a + (b.hari[i] || 0), 0));

    return (
        <div className="overflow-x-auto rounded-2xl border border-slate-100">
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
}

function Divisi({ zonaDetail, periode, zonaAwal, urut }) {
    const daftar = urut.filter((k) => zonaDetail?.[k]);
    const [kode, setKode] = useState(() => (zonaAwal && zonaDetail?.[zonaAwal] ? zonaAwal : daftar.find((k) => zonaDetail[k].frekuensi > 0) ?? daftar[0]));

    if (!daftar.length) return <Kosong />;

    const z = zonaDetail[kode];
    const labelHari = Array.from({ length: periode.hari }, (_, i) => String(i + 1));
    const totalHari = labelHari.map((_, i) => z.harian.reduce((a, b) => a + (b.hari[i] || 0), 0));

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
                <Kosong>Belum ada RRF terverifikasi untuk {z.label} pada {BULAN[periode.bulan - 1]} {periode.tahun}.</Kosong>
            ) : (
                <>
                    <div>
                        <h3 className="mb-1 text-sm font-bold text-slate-900">Daily problem mesin {z.label} (menit)</h3>
                        <Grafik labels={labelHari} seri={[{ nama: 'Downtime', warna: warnaZona(z.zona), nilai: totalHari }]} garis={[{ nama: 'Target', warna: '#f59e0b', nilai: z.target ?? null }]} />
                    </div>
                    <TabelHari judul="Line" kunci="line" baris={z.harian} hari={periode.hari} targetHari={z.target} />
                    <h3 className="pt-2 text-sm font-bold text-slate-900">Model problem mesin (menit)</h3>
                    <TabelHari judul="Problem" kunci="problem" baris={z.problem} hari={periode.hari} />
                </>
            )}
        </div>
    );
}

/* ---------- TAB LIST PROBLEM ---------- */

function ListProblem({ data }) {
    const [cari, setCari] = useState('');

    if (!data.length) return <Kosong />;

    const q = cari.trim().toLowerCase();
    const tampil = q
        ? data.filter((a) => [a.line, a.problem, a.mesin, a.mesin_no, a.rrf_no, a.pic, a.divisi, a.zona ? `zona ${a.zona}` : ''].join(' ').toLowerCase().includes(q))
        : data;

    return (
        <div>
            <div className="border-b border-slate-100 p-3">
                <div className="relative max-w-md">
                    <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input value={cari} onChange={(e) => setCari(e.target.value)} placeholder="Cari line, problem, nomor mesin, RRF, PIC, zona..." className="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 text-xs text-slate-700 outline-none focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10" />
                </div>
            </div>

            <div className="overflow-x-auto">
                <table className="w-full min-w-[1250px] border-separate border-spacing-0">
                    <thead>
                        <tr>
                            {['Tanggal', 'Line', 'Problem', 'Menit', 'Cause', 'Counter measure', 'Sparepart', 'Foto', 'Analisa'].map((h) => <Th key={h}>{h}</Th>)}
                        </tr>
                    </thead>
                    <tbody>
                        {tampil.map((a) => (
                            <tr key={a.rrf_id} className="align-top hover:bg-blue-50/40">
                                <Td className="whitespace-nowrap">
                                    {a.tanggal}
                                    <br />
                                    <Link href={`/mtc/rrf/${a.rrf_id}`} className="font-semibold text-blue-600 hover:underline">{a.rrf_no}</Link>
                                </Td>
                                <Td className="min-w-[150px]">
                                    <b className="text-slate-700">{a.line || '-'}</b>
                                    <br />
                                    <span className="text-[11px] text-slate-400">{a.zona ? `Zona ${a.zona} · ` : ''}{a.divisi} · {a.mesin_no ?? '-'}</span>
                                </Td>
                                <Td className="min-w-[170px] font-semibold text-slate-800">{a.problem}</Td>
                                <Td className="text-right font-bold text-slate-800">{angka(a.menit)}</Td>
                                <Td className="min-w-[200px] whitespace-pre-line">{a.root_cause || '-'}</Td>
                                <Td className="min-w-[240px] whitespace-pre-line">{a.counter_measure || '-'}</Td>
                                <Td className="min-w-[150px]">
                                    {a.parts.length ? a.parts.map((p, i) => <div key={i}>{p.part_name} ×{p.qty}</div>) : <span className="text-slate-300">-</span>}
                                </Td>
                                <Td>
                                    <div className="flex gap-1.5">
                                        {a.photos.slice(0, 2).map((f, i) => (
                                            <a key={i} href={f.url} target="_blank" rel="noreferrer" title={`Foto ${f.tipe}`} className="block h-12 w-12 overflow-hidden rounded-lg border border-slate-200">
                                                <img src={f.url} alt={f.tipe} className="h-full w-full object-cover" />
                                            </a>
                                        ))}
                                    </div>
                                </Td>
                                <Td>
                                    <div className="flex flex-col gap-1.5">
                                        <Link href={`/mtc/laporan/analisa/${a.rrf_id}`} className={`inline-flex justify-center whitespace-nowrap rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition ${a.ada_analisa ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-blue-50 hover:text-blue-700'}`}>
                                            {a.ada_analisa ? 'Lihat analisa' : 'Isi analisa'}
                                        </Link>
                                        {a.ada_analisa && (
                                            <a href={`/mtc/laporan/analisa/${a.rrf_id}/export`} className="inline-flex items-center justify-center gap-1 rounded-lg border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700 hover:bg-emerald-50">
                                                <FileSpreadsheet className="h-3 w-3" /> Report
                                            </a>
                                        )}
                                        {a.hasil && <span className={`text-center text-[11px] font-semibold ${a.hasil === 'Efektif' ? 'text-emerald-600' : 'text-rose-600'}`}>{a.hasil}</span>}
                                    </div>
                                </Td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {tampil.length === 0 && <Kosong>Tidak ada yang cocok dengan pencarian.</Kosong>}
            </div>
        </div>
    );
}

/* ---------- HALAMAN ---------- */

export default function Index({ laporan, filters, weekly, weeklyTahunan, weeklyMingguan, lantaiOptions = [], kategori = [], peran, bisaEdit }) {
    const [tab, setTab] = useState(() => {
        if (typeof window === 'undefined') return 'downtime';

        const t = new URLSearchParams(window.location.search).get('tab');

        if (t === 'activity' || t === 'listproblem') return 'list';
        if (t === 'ringkasan') return 'downtime';

        return TABS.some(([k]) => k === t) ? t : 'downtime';
    });

    // zona yang dipilih dari kartu ringkas -> dibuka di tab "Per zona"
    const [zonaPilih, setZonaPilih] = useState('');

    const { periode, ringkasan, perZona, zonaDetail, listProblem = [], mttrMtbf } = laporan;
    const ubah = (patch) => router.get('/mtc/laporan', { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

    const mtbfBulan = mttrMtbf?.total?.mtbf?.[periode.bulan - 1];

    const bukaZona = (kode) => {
        setZonaPilih(kode);
        setTab('divisi');
    };

    return (
        <ProduksiLayout judul="Laporan Problem Mesin" tampilNotifikasi={false}>
            <Head title="Laporan Problem Mesin" />

            <div className="space-y-4 pb-2">
                <section className={`${card} flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5`}>
                    <div className="flex items-center gap-3.5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-500/30">
                            <BarChart3 className="h-5 w-5" />
                        </div>
                        <div>
                            <h1 className="text-lg font-bold tracking-tight text-slate-900">Laporan Problem Mesin</h1>
                            <p className="mt-0.5 text-xs text-slate-500">RRF terverifikasi · {BULAN[periode.bulan - 1]} {periode.tahun}</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <select className={selectCls} value={filters.bulan} onChange={(e) => ubah({ bulan: e.target.value })} aria-label="Bulan">
                            {BULAN.map((b, i) => <option key={b} value={i + 1}>{b}</option>)}
                        </select>
                        <input type="number" className={`${selectCls} w-24`} value={filters.tahun} min="2020" max="2100" onChange={(e) => e.target.value.length === 4 && ubah({ tahun: e.target.value })} aria-label="Tahun" />
                        <Link href="/mtc/laporan/target" className={tombol} title="Target downtime"><TargetIcon className="h-4 w-4" /> Target</Link>
                        <a href={`/mtc/laporan/export?${new URLSearchParams({ tahun: filters.tahun, bulan: filters.bulan })}`} className="inline-flex h-10 items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                            <FileSpreadsheet className="h-4 w-4" /> Excel
                        </a>
                    </div>
                </section>

                {ringkasan.tanpa_zona > 0 && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <p>{ringkasan.tanpa_zona} RRF belum terpetakan ke zona. Cek nama line di menu Zona &amp; Mesin, pastikan kolom zona diisi angka tunggal (1, 2, 3, 4, atau 5), bukan &quot;3&amp;4&quot;.</p>
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3 xl:grid-cols-5">
                    <Ringkas label="Total downtime" nilai={angka(ringkasan.menit)} satuan="menit" icon={Clock3} tone="bg-blue-50 text-blue-600" />
                    <Ringkas label="Kejadian" nilai={angka(ringkasan.frekuensi)} satuan="kali" icon={Wrench} tone="bg-amber-50 text-amber-600" />
                    <Ringkas label="MTTR" nilai={angka(ringkasan.rata_menit)} satuan="menit" icon={BarChart3} tone="bg-emerald-50 text-emerald-600" />
                    <Ringkas label="MTBF" nilai={mtbfBulan == null ? '-' : desimal(mtbfBulan)} satuan="jam" icon={Gauge} tone="bg-violet-50 text-violet-600" />
                    <Ringkas label="Mesin bermasalah" nilai={angka(ringkasan.mesin)} satuan="unit" icon={AlertTriangle} tone="bg-rose-50 text-rose-600" />
                </div>

                <div className="flex flex-wrap gap-2">
                    {perZona.map((z) => (
                        <button
                            key={`${z.zona}-${z.label}`}
                            type="button"
                            disabled={z.zona === '-'}
                            onClick={() => bukaZona(z.zona)}
                            title={z.zona === '-' ? undefined : 'Lihat detail zona ini'}
                            className="cursor-pointer rounded-xl border border-slate-200 bg-white px-3 py-2 text-left text-xs transition hover:border-blue-300 disabled:cursor-default disabled:hover:border-slate-200"
                        >
                            {z.zona !== '-' && <i className="mr-1.5 inline-block h-2.5 w-2.5 rounded-sm align-middle" style={{ background: warnaZona(z.zona) }} />}
                            <b className="text-slate-700">{z.label}</b>
                            <span className="ml-2 text-slate-500">{angka(z.menit)} mnt · {angka(z.frekuensi)}x</span>
                            {z.target != null && <span className={`ml-2 font-semibold ${z.menit > z.target ? 'text-rose-600' : 'text-emerald-600'}`}>target {angka(z.target)}</span>}
                        </button>
                    ))}
                </div>

                <section className={`${card} overflow-hidden`}>
                    <div className="flex flex-wrap gap-1 border-b border-slate-100 px-3 pt-3">
                        {TABS.map(([k, label]) => (
                            <button key={k} type="button" onClick={() => setTab(k)} className={`cursor-pointer rounded-t-lg px-4 py-2.5 text-xs font-semibold transition ${tab === k ? 'border-b-2 border-blue-600 text-blue-700' : 'text-slate-500 hover:text-slate-800'}`}>{label}</button>
                        ))}
                    </div>

                    {tab === 'downtime' && <Downtime laporan={laporan} />}
                    {tab === 'mttr' && (
                        <div className="p-4 sm:p-5">
                            <MttrMtbf data={mttrMtbf} tahun={periode.tahun} />
                        </div>
                    )}
                    {tab === 'weekly' && weekly?.length > 0 && (
                        <>
                            <WeeklyTahunan data={weeklyTahunan} />
                            <WeeklyMingguan data={weeklyMingguan} periode={periode} />
                            {weekly.map((w, i) => (
                                <div key={w.periode.lantai} className={i > 0 ? 'border-t border-slate-100' : ''}>
                                    <MtcWeeklyPanel laporan={w} bisaEdit={bisaEdit} peran={peran} kategori={kategori} tampilPeringatan={i === 0} />
                                </div>
                            ))}
                        </>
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
                    {tab === 'list' && <ListProblem data={listProblem} />}
                </section>
            </div>
        </ProduksiLayout>
    );
}