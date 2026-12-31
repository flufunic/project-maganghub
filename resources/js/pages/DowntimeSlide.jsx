import React, { useEffect, useId, useRef, useState } from 'react';
import ActivityDowntime from './ActivityDowntime';

const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
const jumlah = (a = []) => a.reduce((x, y) => x + Number(y || 0), 0);
const fmt = (v) => Number(v || 0).toLocaleString('id-ID', { maximumFractionDigits: 1 });

/** Tiga kartu ringkas setahun. */
export function kpiDowntime({ tahun, tahunList = [], mttrMtbf }) {
    const t = tahunList.find((x) => Number(x.tahun) === Number(tahun));
    const menit = jumlah(t?.menit);
    const kali = jumlah(t?.frekuensi);
    const m = mttrMtbf?.total;
    let mtbf = 0;

    if (m) {
        const bln = m.mtbf.map((v, i) => (v != null ? i : -1)).filter((i) => i >= 0);
        const ambil = (a) => jumlah(bln.map((i) => a[i]));
        if (bln.length) mtbf = Math.max(0, ambil(m.target_mtbf) - ambil(m.downtime)) / Math.max(1, ambil(m.frekuensi));
    }

    return [
        { label: 'Total downtime', value: menit, suffix: ' mnt', hint: fmt(kali) + ' kejadian' },
        { label: 'MTTR', value: kali ? menit / kali : 0, decimals: 1, suffix: ' mnt', hint: 'Rata-rata perbaikan' },
        { label: 'MTBF', value: mtbf, decimals: 1, suffix: ' mnt', hint: 'Rata-rata antar kerusakan' },
    ];
}

const ZONA = { 1: '#2563eb', 2: '#10b981', 3: '#8b5cf6', 4: '#ec4899', 5: '#06b6d4', lama: '#94a3b8' };
const warnaZ = (k) => ZONA[k] ?? '#f59e0b';
const GRUP = ['#2563eb', '#8b5cf6', '#10b981'];

const CSS = `
@keyframes dtMasuk { from { opacity: 0; transform: translateX(40px); } }
@keyframes dtTumbuh { from { transform: scaleY(0); } }
.dt-masuk { animation: dtMasuk .5s ease-out both; }
.dt-tumbuh { transform-box: fill-box; transform-origin: bottom; animation: dtTumbuh .7s ease-out both; }
.dt-kartu { content-visibility: auto; contain-intrinsic-size: auto 500px; }
.dt-jalar { animation: dtJalar 1.6s cubic-bezier(.45,0,.2,1) .2s both; }
.dt-titik { transform-box: fill-box; transform-origin: center; animation: dtTitik .35s cubic-bezier(.3,1.6,.5,1) both; }
.dt-pudar { animation: dtPudar .8s ease-out .9s both; }
.dt-kartu:not(.dt-lihat) * { animation-play-state: paused !important; }
@keyframes dtJalar { from { clip-path: inset(-20px 100% -20px -10px); } to { clip-path: inset(-20px -20px -20px -10px); } }
@keyframes dtTitik { from { opacity: 0; transform: scale(0); } }
@keyframes dtPudar { from { opacity: 0; } }
@media (prefers-reduced-motion: reduce) { .dt-masuk, .dt-tumbuh, .dt-jalar, .dt-titik, .dt-pudar { animation: none; } }
`;

const bulat = (v) => {
    const p = 10 ** Math.floor(Math.log10(Math.max(v, 1)));
    return Math.ceil((v / p) * 2) / 2 * p;
};

function Kartu({ judul, ket, children }) {
    const ref = useRef(null);
    const [lihat, setLihat] = useState(false);

    // animasi baru dimulai ketika kartu masuk layar
    useEffect(() => {
        const io = new IntersectionObserver(([e]) => {
            if (e.isIntersecting) { setLihat(true); io.disconnect(); }
        }, { threshold: 0.15 });
        io.observe(ref.current);

        return () => io.disconnect();
    }, []);

    return (
        <section ref={ref} className={`dt-kartu min-w-0 rounded-3xl bg-gradient-to-b from-white to-slate-50 p-5 text-slate-700 ring-1 ring-sky-200/60 ${lihat ? 'dt-lihat' : ''}`}>
            <h3 className="flex items-center gap-2 text-sm font-extrabold text-slate-900">
                <i className="h-4 w-1.5 rounded-full bg-gradient-to-b from-sky-400 to-blue-700" />{judul}
            </h3>
            {ket && <p className="mb-2 mt-0.5 text-xs text-slate-400">{ket}</p>}
            {children}
        </section>
    );
}

function Tabel({ kepala, baris }) {
    return (
        <div className="mt-3 overflow-x-auto rounded-xl border border-slate-100">
            <table className="w-full text-center text-[11px]">
                <thead className="bg-[#0b1a4d] text-white">
                    <tr>{kepala.map((h) => <th key={h} className="px-1.5 py-2">{h}</th>)}</tr>
                </thead>
                <tbody>
                    {baris.map((r, i) => (
                        <tr key={i} className="border-t border-slate-100">
                            {r.map((c, j) => <td key={j} className={`px-1.5 py-1.5 ${j ? '' : 'text-left font-bold'}`}>{c}</td>)}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

/**
 * Grafik bulanan. seri: [{nama, warna, nilai[], garis?}], target: [{nama, warna, nilai[]}] (garis menyambung).
 * Seri `garis` = garis + titik, selain itu batang (tumpuk = disusun).
 */
function Grafik({ judul, ket, seri, target = [], tumpuk = false, dasar = 0, atas, W = 1400, H = 440 }) {
    const [sembunyi, setSembunyi] = useState({});
    const uid = useId().replace(/:/g, '');
    const tampil = seri.filter((x) => !sembunyi[x.nama]);
    const tgt = target.filter((x) => !sembunyi[x.nama]);
    const batang = tampil.filter((x) => !x.garis);
    const total = BLN.map((_, i) => jumlah(batang.map((x) => x.nilai[i])));
    const semua = [...(tumpuk ? total : []), ...[...tampil, ...tgt].flatMap((x) => x.nilai)].map((v) => Number(v || 0));
    const puncak = atas ?? bulat(Math.max(1, ...semua) * 1.05);
    const L = 52, T = 22, B = 30, iw = W - L - 10, ih = H - T - B, gw = iw / 12;
    const x = (i) => L + gw * i + gw / 2;
    const y = (v) => T + ih - (Math.max(0, Number(v || 0) - dasar) / (puncak - dasar)) * ih;
    const bw = tumpuk || batang.length < 2 ? Math.min(gw * 0.48, 56) : Math.min((gw * 0.7) / batang.length, 34);
    const titik = (a) => a.map((v, i) => (v == null ? null : `${x(i)},${y(v)}`)).filter(Boolean).join(' ');
    const semuaSeri = [...seri, ...target];
    const info = [...tampil, ...tgt];

    return (
        <Kartu judul={judul} ket={ket}>
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none">
                <defs>
                    {seri.map((s, k) => (
                        <linearGradient key={s.nama} id={uid + k} x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor={s.warna} />
                            <stop offset="100%" stopColor={s.warna} stopOpacity="0.7" />
                        </linearGradient>
                    ))}
                </defs>
                {[0, 1, 2, 3, 4].map((n) => dasar + ((puncak - dasar) * n) / 4).map((v) => (
                    <g key={v}>
                        <line x1={L} x2={W - 10} y1={y(v)} y2={y(v)} stroke="#eef2f7" />
                        <text x={L - 8} y={y(v) + 4} fontSize="12" textAnchor="end" fill="#94a3b8">{fmt(v)}</text>
                    </g>
                ))}
                {BLN.map((b, i) => <text key={b} x={x(i)} y={H - 8} fontSize="13" textAnchor="middle" fill="#475569">{b}</text>)}

                {batang.map((s, k) => s.nilai.map((v, i) => {
                    if (!v) return null;
                    const bawah = tumpuk ? jumlah(batang.slice(0, k).map((z) => z.nilai[i])) : dasar;
                    const kiri = tumpuk ? x(i) - bw / 2 : x(i) - (bw * batang.length) / 2 + bw * k;
                    const puncakNya = tumpuk ? bawah + Number(v) : v;

                    return (
                        <g key={s.nama + i}>
                            <rect className="dt-tumbuh" x={kiri} y={y(puncakNya)} width={bw - 2} height={Math.max(0, y(bawah) - y(puncakNya))} rx={tumpuk ? 0 : 6} fill={`url(#${uid}${seri.indexOf(s)})`} />
                            {!tumpuk && <text x={kiri + bw / 2 - 1} y={y(v) - 6} fontSize="12" fontWeight="700" textAnchor="middle" fill="#0f172a">{fmt(v)}</text>}
                        </g>
                    );
                }))}
                {tumpuk && total.map((v, i) => v > 0 && <text key={i} x={x(i)} y={y(v) - 6} fontSize="12" fontWeight="700" textAnchor="middle" fill="#0f172a">{fmt(v)}</text>)}

                <g className="dt-jalar">
                    {tgt.map((s) => <polyline key={s.nama} points={titik(s.nilai)} fill="none" stroke={s.warna} strokeWidth="2" strokeDasharray="8 6" />)}
                </g>

                {tampil.filter((s) => s.garis).map((s) => (
                    <g key={s.nama}>
                        <polygon className="dt-pudar" points={`${x(0)},${T + ih} ${titik(s.nilai)} ${x(s.nilai.length - 1)},${T + ih}`} fill={s.warna} fillOpacity="0.07" />
                        <g className="dt-jalar">
                            <polyline points={titik(s.nilai)} fill="none" stroke={s.warna} strokeWidth="3" strokeLinejoin="round" strokeLinecap="round" />
                        </g>
                        {s.nilai.map((v, i) => <circle key={i} className="dt-titik" style={{ animationDelay: 250 + i * 120 + 'ms' }} cx={x(i)} cy={y(v)} r="5.5" fill="#fff" stroke={s.warna} strokeWidth="3" />)}
                    </g>
                ))}

                {BLN.map((b, i) => {
                    const tx = Math.min(Math.max(x(i) - 90, L), W - 200);

                    return (
                        <g key={b} className="group">
                            <rect x={L + gw * i} y={T} width={gw} height={ih} className="fill-transparent group-hover:fill-blue-500/5" />
                            <g className="pointer-events-none invisible group-hover:visible">
                                <rect x={tx} y={T} width="190" height={28 + info.length * 18} rx="10" fill="#0b1a4d" />
                                <text x={tx + 12} y={T + 18} fontSize="13" fontWeight="700" fill="#fff">{b}</text>
                                {info.map((s, k) => (
                                    <g key={s.nama} fontSize="12">
                                        <circle cx={tx + 15} cy={T + 34 + k * 18} r="4" fill={s.warna} />
                                        <text x={tx + 25} y={T + 38 + k * 18} fill="#cbd5e1">{s.nama}</text>
                                        <text x={tx + 178} y={T + 38 + k * 18} textAnchor="end" fontWeight="700" fill="#fff">{s.nilai[i] == null ? '-' : fmt(s.nilai[i])}</text>
                                    </g>
                                ))}
                            </g>
                        </g>
                    );
                })}
            </svg>

            <div className="mt-1 flex flex-wrap justify-center gap-2">
                {semuaSeri.map((s, k) => (
                    <button key={s.nama} type="button" onClick={() => setSembunyi((v) => ({ ...v, [s.nama]: !v[s.nama] }))}
                        className={`flex cursor-pointer items-center gap-1.5 rounded-full border border-slate-200 px-3 py-1 text-[11px] font-semibold ${sembunyi[s.nama] ? 'opacity-40' : ''}`}>
                        <i className={k >= seri.length ? 'w-4 border-t-2 border-dashed' : 'h-2.5 w-2.5 rounded-full'} style={k >= seri.length ? { borderColor: s.warna } : { background: s.warna }} />
                        {s.nama}
                    </button>
                ))}
            </div>

            <Tabel kepala={['Data', ...BLN]} baris={semuaSeri.map((s) => [s.nama, ...BLN.map((_, i) => (s.nilai[i] ? fmt(s.nilai[i]) : '·'))])} />
        </Kartu>
    );
}

function Pareto({ judul, data = [], warna, W = 1400 }) {
    const H = 380, L = 52, T = 24, B = 100, iw = W - L - 50, ih = H - T - B, gw = iw / Math.max(data.length, 1);
    const puncak = bulat(Math.max(1, ...data.map((p) => p.menit)) * 1.05);
    const x = (i) => L + gw * i + gw / 2;
    const y = (v, m = puncak) => T + ih - (v / m) * ih;

    // grafik "semua zona" membawa keterangan "Zona 3 - Sewing"; pareto per zona tidak
    const zonaDari = (p) => {
        const d = p.per_divisi?.[0]?.divisi ?? '';
        return d.startsWith('Zona ') ? d : null;
    };
    const warnaBatang = (p) => ZONA[zonaDari(p)?.match(/Zona (\w+)/)?.[1]] ?? warna;
    const keterangan = [...new Map(data.filter(zonaDari).map((p) => [zonaDari(p), warnaBatang(p)]))].sort();

    return (
        <Kartu judul={judul} ket="10 teratas (menit), garis kuning = kumulatif">
            {!data.length ? <p className="py-8 text-center text-xs text-slate-400">Belum ada data.</p> : (
                <>
                    <svg viewBox={`0 0 ${W} ${H}`} className="w-full select-none">
                        <line x1={L} x2={W - 50} y1={T + ih} y2={T + ih} stroke="#e2e8f0" />
                        {data.map((p, i) => (
                            <g key={`${p.problem}-${i}`}>
                                <rect className="dt-tumbuh" x={x(i) - Math.min(gw * 0.3, 30)} y={y(p.menit)} width={Math.min(gw * 0.6, 60)} height={T + ih - y(p.menit)} rx="6" fill={warnaBatang(p)}>
                                    <title>{`${p.problem}${zonaDari(p) ? ` (${zonaDari(p)})` : ''}: ${fmt(p.menit)} menit, ${p.frekuensi}x`}</title>
                                </rect>
                                <text x={x(i)} y={y(p.menit) - 6} fontSize="12" fontWeight="700" textAnchor="middle" fill="#0f172a">{fmt(p.menit)}</text>
                                <text x={x(i)} y={T + ih + 16} fontSize="11" textAnchor="end" fill="#475569" transform={`rotate(-30 ${x(i)} ${T + ih + 16})`}>
                                    {p.problem.length > 22 ? p.problem.slice(0, 21) + '…' : p.problem}
                                </text>
                            </g>
                        ))}
                        <g className="dt-jalar"><polyline points={data.map((p, i) => `${x(i)},${y(p.kumulatif, 100)}`).join(' ')} fill="none" stroke="#f59e0b" strokeWidth="2.5" /></g>
                        {data.map((p, i) => <text key={i} x={x(i) + 8} y={y(p.kumulatif, 100) - 6} fontSize="11" fill="#b45309">{p.kumulatif}%</text>)}
                    </svg>

                    {keterangan.length > 0 && (
                        <div className="flex flex-wrap justify-center gap-3 text-[11px] font-semibold">
                            {keterangan.map(([nama, w]) => (
                                <span key={nama} className="flex items-center gap-1.5">
                                    <i className="h-2.5 w-2.5 rounded-sm" style={{ background: w }} /> {nama}
                                </span>
                            ))}
                        </div>
                    )}

                    <Tabel
                        kepala={['Problem', 'Menit', 'Kali', 'Kumulatif']}
                        baris={data.map((p) => [
                            zonaDari(p) ? `${p.problem} · ${zonaDari(p)}` : p.problem,
                            fmt(p.menit), p.frekuensi, p.kumulatif + '%',
                        ])}
                    />
                </>
            )}
        </Kartu>
    );
}

function Isi({ slide, data }) {
    const { tahunList = [], zonaTahun, mttrMtbf, efisiensi = [] } = data;
    const zona = zonaTahun?.zona ?? [];

    if (slide === 'dt_tahun') {
        const list = tahunList.slice(-3);
        const warna = ['#10b981', '#94a3b8', '#2563eb'].slice(-list.length);
        const garisTarget = ['#10b981', '#94a3b8', '#f59e0b'].slice(-list.length);

        return (
            <>
                <Grafik judul="Downtime per tahun (menit)" ket="Garis putus-putus = target tiap tahun."
                    seri={list.map((t, i) => ({ nama: String(t.tahun), warna: warna[i], nilai: t.menit, garis: i < list.length - 1 }))}
                    target={list.map((t, i) => ({ nama: 'Target ' + t.tahun, warna: garisTarget[i], nilai: t.target ?? [] }))} />
                <Pareto judul={`Pareto problem ${data.tahun}, semua zona`} data={zonaTahun?.paretoSemua?.menit} warna="#2563eb" />
            </>
        );
    }

    if (slide === 'dt_zona') {
        const batas = Number(data.tahun) === 2026 ? 307 : null; // samakan dengan Index.jsx
        const tampil = batas ? zona.filter((z) => z.kode !== 'lama') : zona;

        return (
            <>
                <Grafik tumpuk={!batas} judul="Downtime per zona (menit)" ket="Garis kuning = target."
                    seri={tampil.map((z) => ({ nama: z.label, warna: warnaZ(z.kode), nilai: z.menit }))}
                    target={[{
                        nama: batas ? 'Target per zona' : 'Target',
                        warna: '#f59e0b',
                        nilai: batas ? Array(12).fill(batas) : zonaTahun?.total?.target ?? [],
                    }]} />
                <div className="grid gap-4 xl:grid-cols-2">
                    {(zonaTahun?.paretoZona ?? []).map((z) => <Pareto key={z.kode} W={760} judul={'Pareto ' + z.label} data={z.menit} warna={warnaZ(z.kode)} />)}
                </div>
            </>
        );
    }

    if (slide === 'dt_mttr') {
        // satu baris per zona: MTTR di kiri, MTBF di kanan
        return (mttrMtbf?.lantai ?? []).flatMap((l) => l.mttr_zona.map((z) => {
            const mtbf = l.mtbf_zona.find((m) => String(m.kode) === String(z.kode));

            return (
                <div key={z.kode} className="grid gap-4 lg:grid-cols-2">
                    {[['MTTR', z.mttr, l.target_mttr], ['MTBF', mtbf?.mtbf ?? [], l.target_mtbf]].map(([nama, nilai, t]) => (
                        <Grafik key={nama} W={700} H={340} judul={`${nama} ${z.label} (menit)`}
                            seri={[{ nama, warna: warnaZ(z.kode), nilai }]}
                            target={[{ nama: 'Target', warna: '#f59e0b', nilai: t }]} />
                    ))}
                </div>
            );
        }));
    }

    if (slide === 'dt_rca') return <ActivityDowntime tahun={data.tahun} data={data.activity} />;

    if (slide !== 'dt_eff') return null;

    return [['Efisiensi mesin (%)', 'eff_mesin'], ['Efisiensi waktu (%)', 'eff_waktu']].map(([judul, k]) => {
        const nilai = efisiensi.flatMap((l) => [...l[k], ...l['target_' + k]]).filter((v) => v != null).map(Number);
        const dasar = nilai.length ? Math.max(0, Math.floor(Math.min(...nilai) - 2)) : 0;

        return <Grafik key={k} judul={judul} ket={`Sumbu mulai dari ${dasar}%.`} dasar={dasar} atas={100}
            seri={efisiensi.map((l, i) => ({ nama: l.label, warna: GRUP[i % 3], nilai: l[k] }))}
            target={efisiensi.map((l) => ({ nama: 'Target ' + l.label, warna: '#f59e0b', nilai: l['target_' + k] }))} />;
    });
}

const JEDA = 2; // detik diam di atas dan di bawah
const KECEPATAN = 100; // piksel per detik

export default function DowntimeSlide({ slide, data, jalan = false, durasi = 10, onDone }) {
    const kotak = useRef(null);
    const tahan = useRef(0);
    const selesai = useRef(onDone);
    selesai.current = onDone;

    // mouse digerakkan / digulir = berhenti sebentar supaya data hover bisa dibaca
    const jeda = () => { tahan.current = Date.now() + 5000; };

    useEffect(() => {
        const el = kotak.current;
        if (!jalan || !el) return undefined;

        let raf;
        let lalu;
        let awal = 0;
        let akhir = 0;
        let pos = el.scrollTop;

        const langkah = (waktu) => {
            const dt = lalu ? Math.min((waktu - lalu) / 1000, 0.1) : 0;
            lalu = waktu;

            if (Date.now() < tahan.current) {
                pos = el.scrollTop;
            } else {
                const sisa = el.scrollHeight - el.clientHeight;

                if (sisa <= 4) {
                    awal += dt;
                    if (awal >= durasi) return selesai.current?.();
                } else if (awal < JEDA) {
                    awal += dt;
                } else if (pos < sisa - 1) {
                    pos = Math.min(sisa, pos + KECEPATAN * dt);
                    el.scrollTop = pos;
                } else {
                    akhir += dt;
                    if (akhir >= JEDA) return selesai.current?.();
                }
            }

            raf = requestAnimationFrame(langkah);
        };

        raf = requestAnimationFrame(langkah);

        return () => cancelAnimationFrame(raf);
    }, [jalan, durasi, slide]);

    return (
        <div className="h-full min-h-[420px]">
            <style>{CSS}</style>
            <div ref={kotak} onMouseMove={jeda} onWheel={jeda} onTouchStart={jeda} className="dash-scroll h-full overflow-y-auto overscroll-contain pr-2">
                <div key={slide} className="dt-masuk space-y-4 pb-2">
                    <Isi slide={slide} data={data} />
                </div>
            </div>
        </div>
    );
}