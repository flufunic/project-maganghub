import React, { useEffect, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import ProduksiLayout from '../../../Components/ProduksiLayout';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const MODE = [['rekap', 'Terbesar tiap bulan'], ['bulan', '10 besar bulanan'], ['tahun', '10 besar setahun']];

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-sm';
const selectCls = 'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700';
const chip = (aktif) =>
    `cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold ${aktif ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'}`;
const angka = (v) => Number(v || 0).toLocaleString('id-ID');

/**
 * Gabungkan problem yang sama (per divisi), urutkan total menit terbesar.
 * Wakil baris = kejadian yang sudah dianalisa; kalau belum ada, kejadian terlama.
 */
function peringkat(baris, batas) {
    const grup = {};

    baris.forEach((r) => {
        const k = `${r.divisi}|${String(r.problem).trim().replace(/\s+/g, ' ').toLowerCase()}`;
        grup[k] ??= { total: 0, kali: 0, wakil: r };
        const g = grup[k];
        g.total += r.menit;
        g.kali += 1;

        const lebihBaik = r.ada_analisa !== g.wakil.ada_analisa ? r.ada_analisa : r.menit > g.wakil.menit;
        if (lebihBaik) g.wakil = r;
    });

    return Object.values(grup)
        .sort((a, b) => b.total - a.total || b.kali - a.kali)
        .slice(0, batas);
}

export default function Activity({ tahun, baris = [] }) {
    const [mode, setMode] = useState(() => sessionStorage.getItem('activityMode') || 'rekap');
    const [divisi, setDivisi] = useState(() => sessionStorage.getItem('activityDivisi') || '');
    const [bulan, setBulan] = useState(() => Number(sessionStorage.getItem('activityBulan')) || new Date().getMonth() + 1);

    // ingat pilihan, dan supaya tombol kembali di Analisa/Report pulang ke sini
    useEffect(() => {
        sessionStorage.setItem('activityMode', mode);
        sessionStorage.setItem('activityDivisi', divisi);
        sessionStorage.setItem('activityBulan', bulan);
        sessionStorage.setItem('laporanKembali', `/mtc/laporan/activity?tahun=${tahun}`);
    }, [mode, divisi, bulan, tahun]);

    // daftar zona dari data: Sewing otomatis jadi "Zona 3 & 4"
    const daftar = {};
    baris.forEach((r) => {
        daftar[r.divisi] ??= new Set();
        if (r.zona !== '-') daftar[r.divisi].add(r.zona);
    });
    const zonaList = Object.entries(daftar)
        .map(([nama, z]) => ({ nama, zona: [...z].sort() }))
        .sort((a, b) => (a.zona[0] ?? '9').localeCompare(b.zona[0] ?? '9'));
    const label = (z) => (z.zona.length ? `${z.nama} (Zona ${z.zona.join(' & ')})` : z.nama);

    const terpilih = zonaList.some((z) => z.nama === divisi) ? divisi : '';
    const sumber = terpilih ? baris.filter((r) => r.divisi === terpilih) : baris;

    const hasil =
        mode === 'rekap'
            ? BULAN.flatMap((_, i) => peringkat(sumber.filter((r) => r.bulan === i + 1), 1))
            : peringkat(mode === 'bulan' ? sumber.filter((r) => r.bulan === bulan) : sumber, 10);

    const judulZona = terpilih ? label(zonaList.find((z) => z.nama === terpilih)) : 'Semua zona';
    const periode = mode === 'bulan' ? `${BULAN[bulan - 1]} ${tahun}` : `Tahun ${tahun}`;
    const sudah = hasil.filter((g) => g.wakil.ada_analisa).length;

    return (
        <ProduksiLayout judul="Activity Perbaikan Mesin" tampilNotifikasi={false}>
            <Head title="Activity Perbaikan Mesin" />

            <div className="space-y-4 pb-2">
                <section className={`${card} space-y-3 p-4 print:hidden`}>
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div className="flex flex-wrap gap-2">
                            {MODE.map(([k, l]) => (
                                <button key={k} type="button" onClick={() => setMode(k)} className={chip(mode === k)}>{l}</button>
                            ))}
                        </div>

                        <div className="flex flex-wrap items-center gap-2">
                            {mode === 'bulan' && (
                                <select className={selectCls} value={bulan} onChange={(e) => setBulan(Number(e.target.value))} aria-label="Bulan">
                                    {BULAN.map((b, i) => <option key={b} value={i + 1}>{b}</option>)}
                                </select>
                            )}
                            <input
                                type="number"
                                key={tahun}
                                defaultValue={tahun}
                                min="2020"
                                max="2100"
                                aria-label="Tahun"
                                className={`${selectCls} w-24`}
                                onChange={(e) => e.target.value.length === 4 && router.get('/mtc/laporan/activity', { tahun: e.target.value }, { preserveState: true })}
                            />
                            <button type="button" onClick={() => window.print()} className={`${selectCls} inline-flex items-center gap-2`}>
                                <Printer className="h-4 w-4" /> Cetak / PDF
                            </button>
                            <Link href="/mtc/laporan" className={`${selectCls} inline-flex items-center gap-2`}>
                                <ArrowLeft className="h-4 w-4" /> Laporan
                            </Link>
                        </div>
                    </div>

                    <div className="flex flex-wrap gap-2">
                        <button type="button" onClick={() => setDivisi('')} className={chip(!terpilih)}>Semua zona</button>
                        {zonaList.map((z) => (
                            <button key={z.nama} type="button" onClick={() => setDivisi(z.nama)} className={chip(terpilih === z.nama)}>{label(z)}</button>
                        ))}
                    </div>
                </section>

                <section className={`${card} overflow-hidden`}>
                    <div className="border-b border-slate-100 p-4">
                        <h1 className="text-sm font-bold text-slate-900">Activity Perbaikan Mesin · {judulZona} · {periode}</h1>
                        <p className="mt-0.5 text-xs text-slate-500">{sudah} dari {hasil.length} problem sudah dianalisa</p>
                    </div>

                    {!hasil.length ? (
                        <p className="px-4 py-14 text-center text-sm text-slate-400">Belum ada RRF terverifikasi pada periode ini.</p>
                    ) : (
                        <div className="overflow-x-auto print:overflow-visible">
                            <table className="w-full min-w-[1150px] border-separate border-spacing-0 print:min-w-0">
                                <thead>
                                    <tr>
                                        {['No', 'Downtime', 'Bulan', 'Line', 'Problem', 'Cause', 'Foto before / after', 'Countermeasure', 'PIC', 'Ket.'].map((h) => (
                                            <th key={h} className="bg-[#0b1a4d] px-3 py-3 text-left text-xs font-semibold text-white">{h}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody className="align-top text-xs text-slate-600">
                                    {hasil.map(({ wakil: r, total, kali }, i) => (
                                        <tr key={`${r.rrf_id}-${i}`} className="break-inside-avoid [&>td]:border-b [&>td]:border-slate-100 [&>td]:px-3 [&>td]:py-3">
                                            <td>{i + 1}</td>
                                            <td className="whitespace-nowrap">
                                                <b className="text-slate-900">{angka(total)} menit</b>
                                                <span className="block text-slate-400">{kali}x kejadian</span>
                                            </td>
                                            <td className="whitespace-nowrap">{BULAN[r.bulan - 1]}</td>
                                            <td>{r.line || '-'}</td>
                                            <td className="min-w-[150px] font-semibold text-slate-800">
                                                {r.problem}
                                                <span className="block font-normal text-slate-400">{r.divisi}</span>
                                            </td>
                                            <td className="min-w-[180px] whitespace-pre-line">{r.cause || '-'}</td>
                                            <td>
                                                <div className="flex gap-1.5">
                                                    {['before', 'after'].map((tipe) => {
                                                        const f = r.photos.find((p) => p.tipe === tipe);

                                                        return f ? (
                                                            <a key={tipe} href={f.url} target="_blank" rel="noreferrer">
                                                                <img src={f.url} alt={tipe} loading="lazy" className="h-20 w-20 rounded-lg border border-slate-200 object-cover" />
                                                            </a>
                                                        ) : (
                                                            <span key={tipe} className="flex h-20 w-20 items-center justify-center rounded-lg border border-dashed border-slate-200 text-[10px] text-slate-400">{tipe}</span>
                                                        );
                                                    })}
                                                </div>
                                            </td>
                                            <td className="min-w-[200px] whitespace-pre-line">{r.countermeasure || '-'}</td>
                                            <td>{r.pic || '-'}</td>
                                            <td className="whitespace-nowrap">
                                                <span className={`font-semibold ${r.ada_analisa ? 'text-emerald-700' : 'text-rose-600'}`}>
                                                    {!r.ada_analisa ? 'Belum dianalisa' : r.hasil === 'efektif' ? 'Efektif' : r.hasil === 'belum_efektif' ? 'Belum efektif' : 'Sudah dianalisa'}
                                                </span>
                                                <Link href={`/mtc/laporan/analisa/${r.rrf_id}`} className="mt-1 block font-semibold text-blue-600 print:hidden">
                                                    {r.ada_analisa ? 'Lihat analisa' : 'Isi analisa'}
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </section>
            </div>
        </ProduksiLayout>
    );
}