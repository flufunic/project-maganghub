import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, BarChart3, ClipboardList, Clock3, FileSpreadsheet, Search, Target as TargetIcon, Wrench } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';
import { Grafik, Pareto, WARNA, angka } from '../../../Components/GrafikMtc';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const selectCls = 'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10';
const tombol = 'inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700';

const TABS = [['ringkasan', 'Ringkasan'], ['divisi', 'Per divisi'], ['list', 'List problem']];

const jumlah = (a) => a.reduce((x, y) => x + Number(y || 0), 0);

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

/* ---------- TAB RINGKASAN: pareto + downtime per tahun ---------- */

function Ringkasan({ laporan }) {
    const [metrik, setMetrik] = useState('menit');
    const { tahunan, paretoMenit, paretoFrekuensi } = laporan;
    const list = tahunan?.tahunList ?? [];
    const n = list.length;
    const warna = (i) => WARNA[(n - 1 - i) % WARNA.length];

    return (
        <div className="space-y-6 p-4 sm:p-5">
            <section>
                <div className="mb-2 flex flex-wrap items-center justify-between gap-3">
                    <h3 className="text-sm font-bold text-slate-900">Pareto problem</h3>
                    <Toggle nilai={metrik} onChange={setMetrik} opsi={[['menit', 'Menit'], ['frekuensi', 'Frekuensi']]} />
                </div>
                <Pareto data={metrik === 'menit' ? paretoMenit : paretoFrekuensi} metrik={metrik} />
            </section>

            <section>
                <h3 className="mb-1 text-sm font-bold text-slate-900">Downtime per tahun (menit)</h3>
                <p className="mb-2 text-xs text-slate-400">Batang biru = tahun terbaru, garis abu-abu = tahun sebelumnya, garis kuning putus-putus = target, sel merah di tabel = melewati target.</p>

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
        </div>
    );
}

/* ---------- TAB PER DIVISI ---------- */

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
                        {zonaDetail[k].divisi}
                        <span className="ml-1.5 font-medium text-slate-400">{angka(zonaDetail[k].menit)} mnt</span>
                    </button>
                ))}
            </div>

            {z.frekuensi === 0 ? (
                <Kosong>Belum ada RRF terverifikasi untuk {z.divisi} pada {BULAN[periode.bulan - 1]} {periode.tahun}.</Kosong>
            ) : (
                <>
                    <div>
                        <h3 className="mb-1 text-sm font-bold text-slate-900">Daily problem mesin {z.divisi} (menit)</h3>
                        <Grafik labels={labelHari} seri={[{ nama: 'Downtime', warna: '#2563eb', nilai: totalHari }]} garis={[{ nama: 'Target', warna: '#f59e0b', nilai: z.target ?? null }]} />
                    </div>
                    <TabelHari judul="Line" kunci="line" baris={z.harian} hari={periode.hari} targetHari={z.target} />
                    <h3 className="pt-2 text-sm font-bold text-slate-900">Model problem mesin (menit)</h3>
                    <TabelHari judul="Problem" kunci="problem" baris={z.problem} hari={periode.hari} />
                </>
            )}
        </div>
    );
}

/* ---------- TAB LIST PROBLEM (+ activity, sparepart, foto, analisa, pencarian mesin) ---------- */

function ListProblem({ data }) {
    const [cari, setCari] = useState('');

    if (!data.length) return <Kosong />;

    const q = cari.trim().toLowerCase();
    const tampil = q
        ? data.filter((a) => [a.line, a.problem, a.mesin, a.mesin_no, a.rrf_no, a.pic, a.divisi].join(' ').toLowerCase().includes(q))
        : data;

    return (
        <div>
            <div className="border-b border-slate-100 p-3">
                <div className="relative max-w-md">
                    <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input value={cari} onChange={(e) => setCari(e.target.value)} placeholder="Cari line, problem, nomor mesin, RRF, PIC..." className="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-3 text-xs text-slate-700 outline-none focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10" />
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
                                    <span className="text-[11px] text-slate-400">{a.divisi} · {a.mesin_no ?? '-'}</span>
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

export default function Index({ laporan, filters, zonaOptions = [] }) {
    const [tab, setTab] = useState(() => {
        if (typeof window === 'undefined') return 'ringkasan';

        const t = new URLSearchParams(window.location.search).get('tab');

        if (t === 'activity' || t === 'listproblem') return 'list';

        return TABS.some(([k]) => k === t) ? t : 'ringkasan';
    });

    const { periode, ringkasan, perZona, zonaDetail, listProblem = [] } = laporan;
    const ubah = (patch) => router.get('/mtc/laporan', { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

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
                        <select className={selectCls} value={filters.zona} onChange={(e) => ubah({ zona: e.target.value })} aria-label="Zona">
                            <option value="">Semua zona</option>
                            {zonaOptions.map((z) => <option key={z.kode} value={z.kode}>{z.label}</option>)}
                        </select>
                        <Link href="/mtc/laporan/weekly" className={tombol}><ClipboardList className="h-4 w-4" /> Weekly</Link>
                        <Link href="/mtc/laporan/target" className={tombol} title="Target downtime"><TargetIcon className="h-4 w-4" /> Target</Link>
                        <a href={`/mtc/laporan/export?${new URLSearchParams({ tahun: filters.tahun, bulan: filters.bulan, zona: filters.zona || '' })}`} className="inline-flex h-10 items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 text-xs font-semibold text-emerald-700 hover:bg-emerald-100">
                            <FileSpreadsheet className="h-4 w-4" /> Excel
                        </a>
                    </div>
                </section>

                {ringkasan.tanpa_zona > 0 && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <p>{ringkasan.tanpa_zona} RRF belum terpetakan ke zona. Cek nama line di menu Zona &amp; Mesin.</p>
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    <Ringkas label="Total downtime" nilai={angka(ringkasan.menit)} satuan="menit" icon={Clock3} tone="bg-blue-50 text-blue-600" />
                    <Ringkas label="Kejadian" nilai={angka(ringkasan.frekuensi)} satuan="kali" icon={Wrench} tone="bg-amber-50 text-amber-600" />
                    <Ringkas label="MTTR" nilai={angka(ringkasan.rata_menit)} satuan="menit" icon={BarChart3} tone="bg-emerald-50 text-emerald-600" />
                    <Ringkas label="Mesin bermasalah" nilai={angka(ringkasan.mesin)} satuan="unit" icon={AlertTriangle} tone="bg-rose-50 text-rose-600" />
                </div>

                <div className="flex flex-wrap gap-2">
                    {perZona.map((z) => (
                        <button key={z.divisi} type="button" onClick={() => z.zona !== '-' && ubah({ zona: filters.zona === z.zona ? '' : z.zona })} className={`cursor-pointer rounded-xl border bg-white px-3 py-2 text-left text-xs transition hover:border-blue-300 ${filters.zona === z.zona ? 'border-blue-500 ring-2 ring-blue-200' : 'border-slate-200'}`}>
                            <b className="text-slate-700">{z.divisi}</b>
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

                    {tab === 'ringkasan' && <Ringkasan laporan={laporan} />}
                    {tab === 'divisi' && <Divisi key={`${filters.tahun}-${filters.bulan}`} zonaDetail={zonaDetail} periode={periode} zonaAwal={filters.zona || ''} urut={perZona.filter((z) => z.zona !== '-').map((z) => z.zona)} />}
                    {tab === 'list' && <ListProblem data={listProblem} />}
                </section>
            </div>
        </ProduksiLayout>
    );
}