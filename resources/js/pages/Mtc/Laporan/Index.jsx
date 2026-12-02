import React, { useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BarChart3, Clock3, ExternalLink, FileSpreadsheet, History, Target as TargetIcon, Wrench } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const card =
    'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const selectCls =
    'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10';

const angka = (n) => Number(n ?? 0).toLocaleString('id-ID');
const rupiah = (n) => (n === null || n === undefined || n === '' ? '-' : `Rp ${angka(n)}`);

const TABS = [
    ['pareto', 'Pareto problem'],
    ['grafik', 'Grafik downtime'],
    ['harian', 'Harian per line'],
    ['divisi', 'Problem per divisi'],
    ['mingguan', 'Mingguan'],
    ['listproblem', 'List problem internal'],
    ['activity', 'Activity perbaikan'],
    ['sparepart', 'Sparepart'],
];

/** Urutan zona di tampilan (sama seperti Excel lama). */
const URUT_ZONA = ['3 & 4', '2', '1', '5'];

/* ---------- KOMPONEN KECIL ---------- */

const Th = ({ children, className = '' }) => (
    <th className={`whitespace-nowrap border-b border-white/10 bg-[#0b1a4d] px-3 py-3 text-left text-xs font-semibold text-white/90 ${className}`}>
        {children}
    </th>
);

const Td = ({ children, className = '' }) => (
    <td className={`border-b border-slate-100 px-3 py-2.5 text-xs text-slate-600 ${className}`}>{children}</td>
);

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

/* ---------- GRAFIK (kolom berkelompok / ditumpuk + garis target) ---------- */

const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const WARNA_SERI = ['#2563eb', '#10b981', '#8b5cf6', '#ef4444', '#06b6d4', '#ec4899', '#84cc16', '#6366f1'];

/**
 * Kolom berkelompok (atau ditumpuk bila tumpuk = true) + garis (mis. target / akumulasi). SVG murni.
 * batang/garis: [{ nama, warna, nilai: [..], putus? }]
 */
function GrafikKombinasi({ labels, batang, garis = [], tumpuk = false }) {
    const [aktif, setAktif] = useState(null);

    const W = 760, H = 320, L = 52, R = 16, T = 22, B = 38;
    const iw = W - L - R;
    const ih = H - T - B;

    const garisAda = garis.filter((g) => g.nilai && g.nilai.some((v) => v !== null && v !== undefined));

    const semua = [
        ...(tumpuk
            ? labels.map((_, i) => batang.reduce((a, s) => a + Number(s.nilai[i] ?? 0), 0))
            : batang.flatMap((s) => s.nilai.map((v) => Number(v ?? 0)))),
        ...garisAda.flatMap((s) => s.nilai.map((v) => Number(v ?? 0))),
    ];

    const { puncak, ticks } = useMemo(() => {
        const maks = Math.max(...semua, 1);
        const step = langkahBulat(maks / 4);
        const puncak = step * Math.ceil(maks / step);

        return { puncak, ticks: Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step) };
    }, [semua.join(',')]); // eslint-disable-line react-hooks/exhaustive-deps

    const gw = iw / labels.length;
    const n = Math.max(batang.length, 1);
    const lebar = Math.min((gw * 0.78) / n, 26);
    const lebarTumpuk = Math.min(gw * 0.62, 44);
    const y = (v) => T + ih - (v / puncak) * ih;
    const xPusat = (i) => L + gw * i + gw / 2;

    const baris = [...batang, ...garisAda];
    const TW = 190, TH = 24 + baris.length * 15;
    const tipX = aktif !== null ? Math.min(Math.max(xPusat(aktif) - TW / 2, L), W - R - TW) : 0;

    return (
        <div>
            <style>{PARETO_CSS}</style>

            <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img" aria-label="Grafik downtime">
                {ticks.map((v) => (
                    <g key={v}>
                        <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#e2e8f0" strokeDasharray={v === 0 ? '0' : '3 4'} />
                        <text x={L - 8} y={y(v) + 3} fontSize="10" textAnchor="end" fill="#94a3b8">{angka(v)}</text>
                    </g>
                ))}

                {labels.map((lb, i) => (
                    <g key={lb} className="cursor-pointer" onMouseEnter={() => setAktif(i)} onMouseLeave={() => setAktif(null)} onClick={() => setAktif(aktif === i ? null : i)}>
                        <rect x={L + gw * i} y={T} width={gw} height={ih + B - 8} fill={aktif === i ? '#eff6ff' : 'transparent'} />
                        <text x={xPusat(i)} y={T + ih + 18} fontSize="10.5" fontWeight={aktif === i ? 700 : 500} textAnchor="middle" fill={aktif === i ? '#1d4ed8' : '#475569'}>
                            {lb}
                        </text>
                    </g>
                ))}

                {tumpuk
                    ? labels.map((_, i) => {
                          let dasar = 0;

                          return batang.map((s, k) => {
                              const v = Number(s.nilai[i] ?? 0);
                              const h = (v / puncak) * ih;
                              const yAtas = T + ih - dasar - h;
                              dasar += h;

                              if (v <= 0) return null;

                              return (
                                  <rect
                                      key={`${k}-${i}`}
                                      className="par-bar pointer-events-none"
                                      x={xPusat(i) - lebarTumpuk / 2}
                                      y={yAtas}
                                      width={lebarTumpuk}
                                      height={Math.max(h, 1)}
                                      fill={s.warna}
                                      style={{ animationDelay: `${i * 40}ms` }}
                                  />
                              );
                          });
                      })
                    : batang.map((s, k) =>
                          s.nilai.map((v, i) => {
                              const nilai = Number(v ?? 0);
                              const tinggi = Math.max(T + ih - y(nilai), nilai > 0 ? 2 : 0);

                              return (
                                  <rect
                                      key={`${k}-${i}`}
                                      className="par-bar pointer-events-none"
                                      x={xPusat(i) - (n * lebar) / 2 + k * lebar}
                                      y={T + ih - tinggi}
                                      width={Math.max(lebar - 2, 2)}
                                      height={tinggi}
                                      rx="3"
                                      fill={s.warna}
                                      style={{ animationDelay: `${i * 40}ms` }}
                                  />
                              );
                          }),
                      )}

                {garisAda.map((s) => (
                    <g key={s.nama}>
                        <polyline
                            className="par-line"
                            pathLength="1"
                            points={s.nilai.map((v, i) => `${xPusat(i)},${y(Number(v ?? 0))}`).join(' ')}
                            fill="none"
                            stroke={s.warna}
                            strokeWidth="2.5"
                            strokeLinejoin="round"
                            strokeLinecap="round"
                            style={s.putus ? { strokeDasharray: '6 5', animation: 'none' } : undefined}
                        />
                        {s.nilai.map((v, i) => (
                            <circle key={i} cx={xPusat(i)} cy={y(Number(v ?? 0))} r={aktif === i ? 4.5 : 3} fill="#fff" stroke={s.warna} strokeWidth="2" className="pointer-events-none" />
                        ))}
                    </g>
                ))}

                {aktif !== null && (
                    <g className="par-tip" transform={`translate(${tipX}, ${T})`}>
                        <rect width={TW} height={TH} rx="10" fill="#0f172a" opacity="0.94" />
                        <text x="12" y="18" fontSize="11" fontWeight="700" fill="#fff">{labels[aktif]}</text>
                        {baris.map((s, i) => (
                            <g key={s.nama}>
                                <rect x="12" y={26 + i * 15} width="8" height="8" rx="2" fill={s.warna} />
                                <text x="26" y={34 + i * 15} fontSize="10.5" fill="#cbd5e1">
                                    {s.nama.length > 24 ? `${s.nama.slice(0, 23)}…` : s.nama}: {angka(s.nilai[aktif])}
                                </text>
                            </g>
                        ))}
                    </g>
                )}
            </svg>

            <div className="mt-2 flex flex-wrap items-center justify-center gap-x-5 gap-y-1.5 text-[11px] text-slate-500">
                {batang.map((s) => (
                    <span key={s.nama} className="inline-flex items-center gap-1.5">
                        <span className="h-2.5 w-2.5 rounded-sm" style={{ background: s.warna }} /> {s.nama}
                    </span>
                ))}
                {garisAda.map((s) => (
                    <span key={s.nama} className="inline-flex items-center gap-1.5">
                        <span className="h-0.5 w-4 rounded" style={{ background: s.warna }} /> {s.nama}
                    </span>
                ))}
            </div>
        </div>
    );
}

function KartuGrafik({ judul, deskripsi, children }) {
    return (
        <div className="rounded-2xl border border-slate-100 bg-white p-4">
            <h3 className="text-sm font-bold text-slate-900">{judul}</h3>
            {deskripsi && <p className="mt-0.5 text-xs text-slate-400">{deskripsi}</p>}
            <div className="mt-3">{children}</div>
        </div>
    );
}

/** Tabel + grafik "LINE STOP MESIN SURYA CIPTA 2": bulan terakhir + W1..W5, baris Akumulasi, kolom ditumpuk per divisi. */
function BlokLineStop({ judul, deskripsi, labels, baris, nb }) {
    const total = labels.map((_, c) => baris.reduce((a, r) => a + (r.nilai[c] || 0), 0));
    let jalan = 0;
    const akumulasi = total.map((v, c) => (c < nb ? v : (jalan += v)));

    return (
        <KartuGrafik judul={judul} deskripsi={deskripsi}>
            <GrafikKombinasi
                labels={labels}
                tumpuk
                batang={baris.map((r, i) => ({ nama: r.nama, warna: WARNA_SERI[i % WARNA_SERI.length], nilai: r.nilai }))}
                garis={[{ nama: 'Akumulasi', warna: '#f59e0b', nilai: akumulasi }]}
            />

            <div className="mt-4 overflow-x-auto rounded-2xl border border-slate-100">
                <table className="w-full min-w-[560px] border-separate border-spacing-0">
                    <thead>
                        <tr>
                            <Th>Divisi</Th>
                            {labels.map((lb, c) => (
                                <Th key={lb} className={`text-center ${c === nb ? 'border-l border-white/20' : ''}`}>{lb}</Th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {baris.map((r) => (
                            <tr key={r.nama} className="hover:bg-blue-50/40">
                                <Td className="font-semibold text-slate-700">{r.nama}</Td>
                                {r.nilai.map((v, c) => (
                                    <Td key={c} className={`text-center ${c === nb ? 'border-l border-slate-100' : ''} ${v ? 'text-slate-700' : 'text-slate-300'}`}>{angka(v)}</Td>
                                ))}
                            </tr>
                        ))}
                        <tr className="bg-slate-50">
                            <Td className="font-bold text-slate-800">Akumulasi</Td>
                            {akumulasi.map((v, c) => (
                                <Td key={c} className={`text-center font-bold text-slate-900 ${c === nb ? 'border-l border-slate-100' : ''}`}>{angka(v)}</Td>
                            ))}
                        </tr>
                    </tbody>
                </table>
            </div>
        </KartuGrafik>
    );
}

function GrafikTab({ tahunan, mingguan, periode, harian, target, zonaAktif }) {
    if (!tahunan) return <Kosong>Data grafik belum tersedia.</Kosong>;

    const { bulanan, zona, zonaTarget } = tahunan;
    const total = (a) => a.reduce((x, y) => x + y, 0);
    const warna = (i) => WARNA_SERI[i % WARNA_SERI.length];

    const minggu = ['W1', 'W2', 'W3', 'W4', 'W5'];
    const perMinggu = (kunci) => minggu.map((_, i) => mingguan.reduce((a, m) => a + (m[kunci][i] || 0), 0));
    const akumulasi = (arr) => arr.reduce((h, v) => [...h, (h[h.length - 1] ?? 0) + v], []);

    const menitMinggu = perMinggu('menit');
    const frekMinggu = perMinggu('frekuensi');
    const hari = harian.total.map((_, i) => String(i + 1));

    const barisRekap = [
        ['Downtime (menit)', menitMinggu],
        ['Akumulasi downtime', akumulasi(menitMinggu)],
        ['Frekuensi (kali)', frekMinggu],
        ['Akumulasi frekuensi', akumulasi(frekMinggu)],
    ];

    // "LINE STOP MESIN SURYA CIPTA 2": maksimal 3 bulan terakhir (tahun yang sama) + W1..W5 bulan terpilih
    const nb = Math.min(3, periode.bulan);
    const bulanIdx = Array.from({ length: nb }, (_, i) => periode.bulan - nb + i);   // indeks 0-based
    const labelLS = [...bulanIdx.map((m) => `${BLN[m]}/${String(periode.tahun).slice(-2)}`), ...minggu];

    const barisLS = (kunci) =>
        URUT_ZONA.map((k) => {
            const z = zona.find((x) => String(x.zona) === k);
            const mg = mingguan.find((x) => String(x.zona) === k);
            const lewati = zonaAktif && zonaAktif !== k;

            return {
                nama: z?.divisi ?? k,
                nilai: [
                    ...bulanIdx.map((m) => (lewati ? 0 : z?.[kunci]?.[m] ?? 0)),
                    ...(mg?.[kunci] ?? [0, 0, 0, 0, 0]),
                ],
            };
        });

    const ketLS = 'Kolom bulan = total bulan itu, W1 = tanggal 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-28, W5 = 29 dst. Akumulasi W = berjalan.';

    return (
        <div className="space-y-4 p-4 sm:p-5">
            <BlokLineStop judul="Line stop mesin SC2 - downtime (menit)" deskripsi={ketLS} labels={labelLS} baris={barisLS('menit')} nb={nb} />
            <BlokLineStop judul="Line stop mesin SC2 - frekuensi (kali)" deskripsi={ketLS} labels={labelLS} baris={barisLS('frekuensi')} nb={nb} />

            <KartuGrafik
                judul={`Downtime per bulan ${tahunan.tahunLalu} vs ${tahunan.tahun}`}
                deskripsi={`Total ${tahunan.tahun}: ${angka(total(bulanan.ini))} menit, ${tahunan.tahunLalu}: ${angka(total(bulanan.lalu))} menit. Garis = target (dari menu Target).`}
            >
                <GrafikKombinasi
                    labels={BLN}
                    batang={[
                        { nama: `Tahun ${tahunan.tahunLalu}`, warna: '#94a3b8', nilai: bulanan.lalu },
                        { nama: `Tahun ${tahunan.tahun}`, warna: '#2563eb', nilai: bulanan.ini },
                    ]}
                    garis={[
                        { nama: `Target ${tahunan.tahun}`, warna: '#f59e0b', nilai: bulanan.target },
                        { nama: `Target ${tahunan.tahunLalu}`, warna: '#64748b', nilai: bulanan.targetLalu, putus: true },
                    ]}
                />
            </KartuGrafik>

            <KartuGrafik judul={`Downtime per zona ${tahunan.tahun}`} deskripsi="Garis target = rata-rata target zona yang sudah terisi.">
                <GrafikKombinasi
                    labels={BLN}
                    batang={zona.map((z, i) => ({ nama: `Zona ${z.zona} - ${z.divisi}`, warna: warna(i), nilai: z.menit }))}
                    garis={[{ nama: 'Target per zona', warna: '#f59e0b', nilai: zonaTarget }]}
                />
            </KartuGrafik>

            <KartuGrafik
                judul={`Downtime harian, ${BULAN[periode.bulan - 1]} ${periode.tahun}`}
                deskripsi="Line stop per hari. Garis target muncul kalau target bulan ini sudah diisi di menu Target."
            >
                <GrafikKombinasi
                    labels={hari}
                    batang={[{ nama: 'Downtime', warna: '#2563eb', nilai: harian.total }]}
                    garis={[{ nama: 'Target repair', warna: '#f59e0b', nilai: target?.ada ? target.hari : null }]}
                />
            </KartuGrafik>

            <div className="grid gap-4 lg:grid-cols-2">
                <KartuGrafik judul="Downtime per minggu (menit)" deskripsi="W1 = tanggal 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-28, W5 = 29 dst.">
                    <GrafikKombinasi labels={minggu} batang={mingguan.map((m, i) => ({ nama: m.divisi, warna: warna(i), nilai: m.menit }))} />
                </KartuGrafik>

                <KartuGrafik judul="Frekuensi per minggu (kali)" deskripsi="Berapa kali line stop terjadi tiap minggu.">
                    <GrafikKombinasi labels={minggu} batang={mingguan.map((m, i) => ({ nama: m.divisi, warna: warna(i), nilai: m.frekuensi }))} />
                </KartuGrafik>
            </div>

            <div className="overflow-x-auto rounded-2xl border border-slate-100">
                <table className="w-full min-w-[520px] border-separate border-spacing-0">
                    <thead>
                        <tr>
                            <Th>Rekap mingguan</Th>
                            {minggu.map((w) => (
                                <Th key={w} className="text-center">{w}</Th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {barisRekap.map(([label, nilai]) => (
                            <tr key={label} className="hover:bg-blue-50/40">
                                <Td className="font-semibold text-slate-700">{label}</Td>
                                {nilai.map((v, i) => (
                                    <Td key={i} className="text-center">{angka(v)}</Td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </div>
    );
}

/* ---------- PROBLEM PER DIVISI (sheet "Problem <zona>" di Excel lama) ---------- */

/** Tabel hari 1..N: satu baris per line / problem, plus baris TOTAL dan (opsional) TARGET REPAIR. */
function TabelHari({ judulKolom, kunci, baris, hari, targetHari }) {
    const idx = Array.from({ length: hari }, (_, i) => i);
    const totalHari = idx.map((i) => baris.reduce((a, b) => a + (b.hari[i] || 0), 0));
    const total = baris.reduce((a, b) => a + b.total, 0);
    const frek = baris.reduce((a, b) => a + b.frekuensi, 0);

    return (
        <div className="overflow-x-auto rounded-2xl border border-slate-100">
            <table className="w-full border-separate border-spacing-0">
                <thead>
                    <tr>
                        <Th className="sticky left-0 z-10">No</Th>
                        <Th className="sticky left-10 z-10">{judulKolom}</Th>
                        {idx.map((i) => (
                            <Th key={i} className="px-1.5 text-center">{i + 1}</Th>
                        ))}
                        <Th className="text-right">Total</Th>
                        <Th className="text-right">Frek.</Th>
                    </tr>
                </thead>
                <tbody>
                    {baris.map((b, n) => (
                        <tr key={`${b[kunci]}-${n}`} className="hover:bg-blue-50/40">
                            <Td className="sticky left-0 z-10 bg-white text-center">{n + 1}</Td>
                            <Td className="sticky left-10 z-10 min-w-[180px] max-w-[260px] bg-white font-semibold text-slate-700">{b[kunci]}</Td>
                            {b.hari.map((m, i) => (
                                <Td key={i} className={`px-1.5 text-center ${m ? 'bg-blue-50 font-semibold text-blue-700' : 'text-slate-300'}`}>
                                    {m || '·'}
                                </Td>
                            ))}
                            <Td className="text-right font-bold text-slate-800">{angka(b.total)}</Td>
                            <Td className="text-right">{angka(b.frekuensi)}</Td>
                        </tr>
                    ))}

                    {targetHari && (
                        <tr className="bg-amber-50/60">
                            <Td className="sticky left-0 z-10 bg-amber-50" />
                            <Td className="sticky left-10 z-10 bg-amber-50 font-bold text-amber-800">TARGET REPAIR</Td>
                            {targetHari.map((v, i) => (
                                <Td key={i} className="px-1.5 text-center font-semibold text-amber-700">{v}</Td>
                            ))}
                            <Td className="text-right font-bold text-amber-800">{angka(targetHari.reduce((a, c) => a + c, 0))}</Td>
                            <Td />
                        </tr>
                    )}

                    <tr className="bg-slate-50">
                        <Td className="sticky left-0 z-10 bg-slate-50" />
                        <Td className="sticky left-10 z-10 bg-slate-50 font-bold text-slate-800">TOTAL</Td>
                        {totalHari.map((m, i) => (
                            <Td key={i} className={`px-1.5 text-center font-semibold ${targetHari && m > targetHari[i] ? 'bg-rose-50 text-rose-600' : 'text-slate-700'}`}>
                                {m || ''}
                            </Td>
                        ))}
                        <Td className="text-right font-bold text-slate-900">{angka(total)}</Td>
                        <Td className="text-right font-bold text-slate-900">{angka(frek)}</Td>
                    </tr>
                </tbody>
            </table>
        </div>
    );
}

function ProblemDivisi({ zonaDetail, periode, zonaAwal }) {
    const daftar = URUT_ZONA.filter((k) => zonaDetail?.[k]);

    const [kode, setKode] = useState(() => {
        if (zonaAwal && zonaDetail?.[zonaAwal]) return zonaAwal;

        return daftar.find((k) => zonaDetail[k].frekuensi > 0) ?? daftar[0];
    });

    if (!daftar.length) return <Kosong />;

    const z = zonaDetail[kode];
    const hari = periode.hari;
    const labelHari = Array.from({ length: hari }, (_, i) => String(i + 1));
    const totalHari = labelHari.map((_, i) => z.harian.reduce((a, b) => a + (b.hari[i] || 0), 0));

    return (
        <div className="space-y-4 p-4 sm:p-5">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div className="flex flex-wrap gap-2">
                    {daftar.map((k) => (
                        <button
                            key={k}
                            type="button"
                            onClick={() => setKode(k)}
                            className={`cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition ${
                                kode === k ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'
                            }`}
                        >
                            {zonaDetail[k].divisi}
                            <span className="ml-1.5 font-medium text-slate-400">{angka(zonaDetail[k].menit)} mnt</span>
                        </button>
                    ))}
                </div>
                <p className="text-xs text-slate-500">
                    Grafik pareto problem mesin <b className="text-slate-700">{z.divisi}</b>, {BULAN[periode.bulan - 1]} {periode.tahun}
                </p>
            </div>

            {z.frekuensi === 0 ? (
                <Kosong>Belum ada data RRF terverifikasi untuk {z.divisi} pada periode ini.</Kosong>
            ) : (
                <>
                    <KartuGrafik judul="1. Daily problem mesin (menit)" deskripsi="Downtime per hari untuk semua line di divisi ini. Garis kuning = target repair.">
                        <GrafikKombinasi
                            labels={labelHari}
                            batang={[{ nama: 'Downtime', warna: '#2563eb', nilai: totalHari }]}
                            garis={[{ nama: 'Target repair', warna: '#f59e0b', nilai: z.target ?? null }]}
                        />
                        <div className="mt-4">
                            <TabelHari judulKolom="Line" kunci="line" baris={z.harian} hari={hari} targetHari={z.target} />
                        </div>
                    </KartuGrafik>

                    <KartuGrafik judul="2. Model problem mesin (menit)" deskripsi="Jenis problem per hari. Grafik menampilkan maksimal 8 problem teratas.">
                        <GrafikKombinasi
                            labels={labelHari}
                            tumpuk
                            batang={z.problem.slice(0, 8).map((b, i) => ({
                                nama: b.problem.length > 28 ? `${b.problem.slice(0, 27)}…` : b.problem,
                                warna: WARNA_SERI[i % WARNA_SERI.length],
                                nilai: b.hari,
                            }))}
                        />
                        <div className="mt-4">
                            <TabelHari judulKolom="Problem" kunci="problem" baris={z.problem} hari={hari} />
                        </div>
                    </KartuGrafik>
                </>
            )}
        </div>
    );
}

/* ---------- LIST PROBLEM INTERNAL ---------- */

function ListProblem({ data }) {
    if (!data.length) return <Kosong />;

    const teks = (v) => (v ? <span className="whitespace-pre-line">{v}</span> : <span className="text-slate-300">-</span>);

    return (
        <div className="overflow-x-auto">
            <table className="w-full min-w-[2200px] border-separate border-spacing-0">
                <thead>
                    <tr>
                        {['No', 'Tanggal', 'PIC', 'Line (Part Name)', 'Model', 'Shift', 'Problem', 'Divisi', 'Baru/Berulang', 'Faktor', '4M + 1E', 'PIC Follow Up', 'Temporary Action', 'Why 1', 'Why 2', 'Why 3', 'Why 4', 'Why 5', 'Cause', 'Counter Measure (5W+1H)', 'Target Selesai', 'Hasil', 'Foto', 'Aksi'].map((h) => (
                            <Th key={h}>{h}</Th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {data.map((a) => (
                        <tr key={a.rrf_id} className="align-top hover:bg-blue-50/40">
                            <Td className="text-center">{a.no}</Td>
                            <Td className="whitespace-nowrap">{a.tanggal}</Td>
                            <Td className="whitespace-nowrap">{a.pic || '-'}</Td>
                            <Td className="min-w-[160px] font-semibold text-slate-700">{a.line || '-'}</Td>
                            <Td>{a.model || '-'}</Td>
                            <Td>{a.shift || '-'}</Td>
                            <Td className="min-w-[180px] font-semibold text-slate-800">{a.problem}</Td>
                            <Td>{a.divisi}</Td>
                            <Td>{a.jenis_problem || '-'}</Td>
                            <Td>{a.faktor || '-'}</Td>
                            <Td>{a.kategori_4m || '-'}</Td>
                            <Td>{a.pic_followup || '-'}</Td>
                            <Td className="min-w-[200px]">{teks(a.temporary_action)}</Td>
                            <Td className="min-w-[180px]">{teks(a.why_1)}</Td>
                            <Td className="min-w-[180px]">{teks(a.why_2)}</Td>
                            <Td className="min-w-[180px]">{teks(a.why_3)}</Td>
                            <Td className="min-w-[160px]">{teks(a.why_4)}</Td>
                            <Td className="min-w-[160px]">{teks(a.why_5)}</Td>
                            <Td className="min-w-[200px]">{teks(a.root_cause)}</Td>
                            <Td className="min-w-[260px]">{teks(a.counter_measure)}</Td>
                            <Td className="whitespace-nowrap">{a.target_selesai || '-'}</Td>
                            <Td>
                                {a.hasil ? (
                                    <span className={`rounded-full px-2 py-0.5 text-[11px] font-semibold ${a.hasil === 'Efektif' ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}>
                                        {a.hasil}
                                    </span>
                                ) : (
                                    '-'
                                )}
                            </Td>
                            <Td>
                                <div className="flex gap-1.5">
                                    {a.photos.slice(0, 2).map((f, i) => (
                                        <a key={i} href={f.url} target="_blank" rel="noreferrer" title={`Foto ${f.tipe}`} className="relative block h-12 w-12 overflow-hidden rounded-lg border border-slate-200">
                                            <img src={f.url} alt={`Foto ${f.tipe}`} className="h-full w-full object-cover" />
                                            <span className="absolute inset-x-0 bottom-0 bg-slate-900/60 text-center text-[9px] font-semibold text-white">{f.tipe}</span>
                                        </a>
                                    ))}
                                </div>
                            </Td>
                            <Td>
                                <div className="flex flex-col gap-1.5">
                                    <Link
                                        href={`/mtc/laporan/analisa/${a.rrf_id}`}
                                        className={`inline-flex items-center justify-center whitespace-nowrap rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition ${
                                            a.ada_analisa
                                                ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                : 'border-slate-200 bg-white text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700'
                                        }`}
                                    >
                                        {a.ada_analisa ? 'Lihat analisa' : 'Isi analisa'}
                                    </Link>
                                    {a.ada_analisa && (
                                        <a
                                            href={`/mtc/laporan/analisa/${a.rrf_id}/export`}
                                            className="inline-flex items-center justify-center gap-1 whitespace-nowrap rounded-lg border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-50"
                                        >
                                            <FileSpreadsheet className="h-3 w-3" /> Report
                                        </a>
                                    )}
                                </div>
                            </Td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/* ---------- SPAREPART ---------- */

function SparepartTab({ mingguan, rekap }) {
    if (!rekap.length && !mingguan.length) return <Kosong>Belum ada sparepart yang dicatat di RRF pada periode ini.</Kosong>;

    const adaHarga = mingguan.some((p) => p.harga !== null && p.harga !== undefined && p.harga !== '');

    return (
        <div className="space-y-5 p-4 sm:p-5">
            <div>
                <h3 className="text-sm font-bold text-slate-900">Sparepart yang dipakai per week</h3>
                <p className="mt-0.5 text-xs text-slate-400">
                    Satu baris per sparepart yang dipakai di RRF.
                    {!adaHarga && ' Harga dan Qty akhir masih kosong karena data sparepart di RRF belum punya kolom harga / qty_akhir.'}
                </p>
            </div>

            {[1, 2, 3, 4, 5].map((w) => {
                const baris = mingguan.filter((p) => p.minggu === w);

                if (!baris.length) return null;

                return (
                    <div key={w} className="overflow-x-auto rounded-2xl border border-slate-100">
                        <table className="w-full min-w-[820px] border-separate border-spacing-0">
                            <thead>
                                <tr>
                                    <Th>Week {w}</Th>
                                    <Th>Divisi</Th>
                                    <Th>Part</Th>
                                    <Th className="text-right">Qty</Th>
                                    <Th className="text-right">Harga</Th>
                                    <Th className="text-right">Qty akhir</Th>
                                    <Th>Tgl</Th>
                                    <Th>No. RRF</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {baris.map((p, i) => (
                                    <tr key={i} className="hover:bg-blue-50/40">
                                        <Td className="text-slate-400">W{w}</Td>
                                        <Td className="font-semibold text-slate-700">{p.divisi}</Td>
                                        <Td>
                                            {p.part_name}
                                            {p.model_type ? <span className="text-slate-400"> ({p.model_type})</span> : null}
                                        </Td>
                                        <Td className="text-right font-bold text-slate-800">{angka(p.qty)}</Td>
                                        <Td className="text-right">{rupiah(p.harga)}</Td>
                                        <Td className="text-right">{p.qty_akhir ?? '-'}</Td>
                                        <Td>{p.tgl}</Td>
                                        <Td>{p.rrf_no}</Td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                );
            })}

            {rekap.length > 0 && (
                <div>
                    <h3 className="mb-2 text-sm font-bold text-slate-900">Rekap total bulan ini</h3>
                    <div className="overflow-x-auto rounded-2xl border border-slate-100">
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
                                {rekap.map((p, i) => (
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
                </div>
            )}
        </div>
    );
}

/* ---------- HALAMAN ---------- */

export default function Index({ laporan, filters, zonaOptions = [] }) {
    const [tab, setTab] = useState(() => {
        if (typeof window === 'undefined') return 'pareto';

        const t = new URLSearchParams(window.location.search).get('tab');

        return TABS.some(([kode]) => kode === t) ? t : 'pareto';
    });
    const [metrik, setMetrik] = useState('menit');

    const {
        periode, ringkasan, paretoMenit, paretoFrekuensi, harian, mingguan, perZona, zonaDetail,
        activity, listProblem = [], sparepart, sparepartMingguan = [], target, tahunan,
    } = laporan;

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
                        <a
                            href={`/mtc/laporan/export?${new URLSearchParams({ tahun: filters.tahun, bulan: filters.bulan, zona: filters.zona || '' }).toString()}`}
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100"
                        >
                            <FileSpreadsheet className="h-4 w-4" /> Export Excel
                        </a>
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

                    {/* GRAFIK DOWNTIME */}
                    {tab === 'grafik' && (
                        <GrafikTab tahunan={tahunan} mingguan={mingguan} periode={periode} harian={harian} target={target} zonaAktif={filters.zona || ''} />
                    )}

                    {/* HARIAN PER LINE (semua line sesuai filter zona) */}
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

                    {/* PROBLEM PER DIVISI: Daily Problem Mesin + Model Problem Mesin */}
                    {tab === 'divisi' && (
                        <ProblemDivisi key={`${filters.tahun}-${filters.bulan}`} zonaDetail={zonaDetail} periode={periode} zonaAwal={filters.zona || ''} />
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

                    {/* LIST PROBLEM INTERNAL */}
                    {tab === 'listproblem' && <ListProblem data={listProblem} />}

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
                                            <div className="mt-2 flex flex-wrap gap-1.5">
                                                <Link
                                                    href={`/mtc/laporan/analisa/${a.rrf_id}`}
                                                    className={`inline-flex items-center rounded-lg border px-2.5 py-1 text-[11px] font-semibold transition ${
                                                        a.ada_analisa
                                                            ? 'border-emerald-200 bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                                            : 'border-slate-200 bg-white text-slate-600 hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700'
                                                    }`}
                                                >
                                                    {a.ada_analisa ? 'Lihat analisa' : 'Isi analisa'}
                                                </Link>
                                                {a.ada_analisa && (
                                                    <a
                                                        href={`/mtc/laporan/analisa/${a.rrf_id}/export`}
                                                        className="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-50"
                                                    >
                                                        <FileSpreadsheet className="h-3 w-3" /> Report Penanganan
                                                    </a>
                                                )}
                                            </div>
                                        </div>
                                    </article>
                                ))}
                            </div>
                        )
                    )}

                    {/* SPAREPART */}
                    {tab === 'sparepart' && <SparepartTab mingguan={sparepartMingguan} rekap={sparepart} />}
                </section>
            </div>
        </ProduksiLayout>
    );
}