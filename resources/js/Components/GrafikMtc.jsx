import React from 'react';

/** Grafik ringkas dipakai Laporan & Weekly. SVG murni, tooltip bawaan browser (hover pada batang). */

export const angka = (n) => Number(n ?? 0).toLocaleString('id-ID');
export const desimal = (n) => (n === null || n === undefined ? '-' : Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 }));

const langkah = (v) => {
    const p = Math.pow(10, Math.floor(Math.log10(Math.max(v, 1))));
    const n = v / p;

    return (n <= 1 ? 1 : n <= 2 ? 2 : n <= 5 ? 5 : 10) * p;
};

export const WARNA = ['#2563eb', '#94a3b8', '#10b981', '#8b5cf6', '#f59e0b', '#06b6d4'];

/**
 * seri  : [{ nama, warna, nilai: [] }]  -> batang berkelompok
 * garis : [{ nama, warna, nilai: [] | null }] -> garis putus-putus (target)
 */
export function Grafik({ labels, seri, garis = [], fmt = angka }) {
    const W = 760, H = 230, L = 48, R = 12, T = 18, B = 28;
    const iw = W - L - R;
    const ih = H - T - B;

    const garisAda = garis.filter((g) => g.nilai && g.nilai.some((v) => v !== null && v !== undefined));
    const semua = [...seri.flatMap((s) => s.nilai.map((v) => Number(v ?? 0))), ...garisAda.flatMap((g) => g.nilai.map((v) => Number(v ?? 0)))];
    const maks = Math.max(...semua, 1);
    const step = langkah(maks / 4);
    const puncak = step * Math.ceil(maks / step);
    const ticks = Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step);

    const y = (v) => T + ih - (Number(v ?? 0) / puncak) * ih;
    const gw = iw / labels.length;
    const bw = Math.min((gw * 0.8) / seri.length, 28);
    const x = (i) => L + gw * i + gw / 2;
    const tulis = labels.length <= 12 && seri.length <= 2;

    return (
        <div>
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img">
                {ticks.map((v) => (
                    <g key={v}>
                        <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#e2e8f0" strokeDasharray={v === 0 ? '0' : '3 4'} />
                        <text x={L - 6} y={y(v) + 3} fontSize="10" textAnchor="end" fill="#94a3b8">{fmt(v)}</text>
                    </g>
                ))}

                {labels.map((lb, i) => (
                    <text key={lb + i} x={x(i)} y={T + ih + 17} fontSize="10.5" textAnchor="middle" fill="#475569">{lb}</text>
                ))}

                {seri.map((s, k) =>
                    s.nilai.map((v, i) => {
                        const h = Math.max(T + ih - y(v), Number(v) > 0 ? 2 : 0);
                        const bx = x(i) - (seri.length * bw) / 2 + k * bw;

                        return (
                            <g key={`${k}-${i}`}>
                                <title>{`${s.nama} · ${labels[i]}: ${fmt(v)}`}</title>
                                <rect x={bx} y={T + ih - h} width={Math.max(bw - 2, 2)} height={h} rx="3" fill={s.warna} />
                                {tulis && Number(v) > 0 && (
                                    <text x={bx + (bw - 2) / 2} y={T + ih - h - 4} fontSize="9.5" fontWeight="700" textAnchor="middle" fill="#1e293b">{fmt(v)}</text>
                                )}
                            </g>
                        );
                    }),
                )}

                {garisAda.map((g) => (
                    <g key={g.nama}>
                        <polyline points={g.nilai.map((v, i) => `${x(i)},${y(v)}`).join(' ')} fill="none" stroke={g.warna} strokeWidth="2" strokeDasharray={g.solid ? undefined : '6 5'} strokeLinejoin="round" />
                        {g.solid && g.nilai.map((v, i) => (
                            <circle key={i} cx={x(i)} cy={y(v)} r="3" fill="#fff" stroke={g.warna} strokeWidth="2">
                                <title>{`${g.nama} · ${labels[i]}: ${fmt(v)}`}</title>
                            </circle>
                        ))}
                    </g>
                ))}
            </svg>

            <div className="mt-1 flex flex-wrap justify-center gap-x-5 gap-y-1 text-[11px] text-slate-500">
                {seri.map((s) => (
                    <span key={s.nama} className="inline-flex items-center gap-1.5"><span className="h-2.5 w-2.5 rounded-sm" style={{ background: s.warna }} /> {s.nama}</span>
                ))}
                {garisAda.map((g) => (
                    <span key={g.nama} className="inline-flex items-center gap-1.5"><span className="h-0.5 w-4" style={{ background: g.warna }} /> {g.nama}</span>
                ))}
            </div>
        </div>
    );
}

/** Pareto: batang = nilai (biru sampai kumulatif 80%, abu sisanya), garis = kumulatif %. */
export function Pareto({ data, metrik }) {
    if (!data.length) return <p className="py-10 text-center text-sm text-slate-400">Belum ada data.</p>;

    const W = 760, H = 300, L = 48, R = 44, T = 16, B = 80;
    const iw = W - L - R;
    const ih = H - T - B;
    const maks = Math.max(...data.map((d) => d[metrik]), 1);
    const step = langkah(maks / 4);
    const puncak = step * Math.ceil(maks / step);
    const ticks = Array.from({ length: Math.round(puncak / step) + 1 }, (_, i) => i * step);

    const y = (v) => T + ih - (v / puncak) * ih;
    const yp = (p) => T + ih - (p / 100) * ih;
    const bw = iw / data.length;
    const x = (i) => L + bw * i + bw / 2;
    const lebar = Math.min(bw * 0.62, 54);
    const b80 = data.findIndex((d) => d.kumulatif >= 80);

    return (
        <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none" role="img">
            {ticks.map((v) => (
                <g key={v}>
                    <line x1={L} x2={W - R} y1={y(v)} y2={y(v)} stroke="#e2e8f0" strokeDasharray={v === 0 ? '0' : '3 4'} />
                    <text x={L - 6} y={y(v) + 3} fontSize="10" textAnchor="end" fill="#94a3b8">{angka(v)}</text>
                </g>
            ))}
            {[0, 50, 100].map((p) => (
                <text key={p} x={W - R + 6} y={yp(p) + 3} fontSize="10" fill="#d97706">{p}%</text>
            ))}
            <line x1={L} x2={W - R} y1={yp(80)} y2={yp(80)} stroke="#f59e0b" strokeDasharray="5 5" opacity="0.5" />

            {data.map((d, i) => {
                const label = d.problem.length > 16 ? `${d.problem.slice(0, 15)}…` : d.problem;

                return (
                    <g key={d.problem}>
                        <title>{`${d.problem}: ${angka(d.menit)} menit, ${angka(d.frekuensi)} kali, kumulatif ${d.kumulatif}%`}</title>
                        <rect x={x(i) - lebar / 2} y={y(d[metrik])} width={lebar} height={Math.max(T + ih - y(d[metrik]), 2)} rx="5" fill={b80 === -1 || i <= b80 ? '#2563eb' : '#94a3b8'} />
                        <text x={x(i)} y={y(d[metrik]) - 5} fontSize="10" fontWeight="700" textAnchor="middle" fill="#1e293b">{angka(d[metrik])}</text>
                        <text x={x(i)} y={T + ih + 14} fontSize="10" textAnchor="end" fill="#475569" transform={`rotate(-30 ${x(i)} ${T + ih + 14})`}>{label}</text>
                    </g>
                );
            })}

            <polyline points={data.map((d, i) => `${x(i)},${yp(d.kumulatif)}`).join(' ')} fill="none" stroke="#f59e0b" strokeWidth="2.5" strokeLinejoin="round" />
            {data.map((d, i) => (
                <circle key={i} cx={x(i)} cy={yp(d.kumulatif)} r="3.5" fill="#fff" stroke="#f59e0b" strokeWidth="2" />
            ))}
        </svg>
    );
}