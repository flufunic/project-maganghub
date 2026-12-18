import React, { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Save, Target as TargetIcon } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const selectCls = 'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10';
const inputCls = 'h-10 w-32 rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500';

const angka = (n) => Number(n ?? 0).toLocaleString('id-ID');

/** Jumlah hari kerja dalam sebulan: Senin sampai Jumat (Sabtu dan Minggu libur). */
const hariKerja = (tahun, bulan) => {
    const n = new Date(Number(tahun), Number(bulan), 0).getDate();
    let k = 0;

    for (let d = 1; d <= n; d++) {
        const w = new Date(Number(tahun), Number(bulan) - 1, d).getDay();

        if (w !== 0 && w !== 6) k++;
    }

    return k;
};

function KonfirmasiModal({ open, judul, pesan, loading, onYa, onBatal }) {
    useEffect(() => {
        if (!open) return undefined;

        const onKey = (e) => e.key === 'Escape' && !loading && onBatal();

        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [open, loading, onBatal]);

    if (!open) return null;

    return (
        <div className="fixed inset-0 z-[200] flex items-center justify-center bg-slate-950/50 px-4 backdrop-blur-sm" onMouseDown={(e) => e.target === e.currentTarget && !loading && onBatal()}>
            <div role="alertdialog" aria-modal="true" className="w-full max-w-sm overflow-hidden rounded-3xl bg-white shadow-2xl">
                <div className="px-6 pb-5 pt-8 text-center">
                    <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white"><AlertTriangle className="h-7 w-7" /></div>
                    <h3 className="mt-5 text-lg font-bold text-slate-900">{judul}</h3>
                    <p className="mx-auto mt-2 max-w-xs text-sm text-slate-500">{pesan}</p>
                </div>
                <div className="grid grid-cols-2 gap-3 border-t border-slate-100 bg-slate-50 px-6 py-4">
                    <button type="button" onClick={onBatal} disabled={loading} autoFocus className="cursor-pointer rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100">Batal</button>
                    <button type="button" onClick={onYa} disabled={loading} className="cursor-pointer rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-70">{loading ? 'Menyimpan...' : 'Ya, simpan'}</button>
                </div>
            </div>
        </div>
    );
}

function FormTarget({ filters, baris, bisaEdit }) {
    const [konfirmasi, setKonfirmasi] = useState(false);

    // hari kerja bulan ini (Sabtu dan Minggu libur), dipakai untuk total target sebulan
    const hk = hariKerja(filters.tahun, filters.bulan);

    // Satu angka per zona. Data lama yang awal != akhir ditampilkan rata-ratanya.
    const form = useForm({
        tahun: filters.tahun,
        bulan: filters.bulan,
        target: baris.map((b) => ({
            zona: b.zona,
            nilai: b.target_awal == null && b.target_akhir == null ? '' : Math.round((Number(b.target_awal ?? b.target_akhir) + Number(b.target_akhir ?? b.target_awal)) / 2),
        })),
    });

    const ubah = (i, v) => form.setData('target', form.data.target.map((t, n) => (n === i ? { ...t, nilai: v } : t)));

    const kirim = () => {
        form.transform((d) => ({
            tahun: d.tahun,
            bulan: d.bulan,
            // satu angka dikirim ke kedua kolom lama, jadi target sama tiap hari
            target: d.target.map((t) => ({ zona: t.zona, target_awal: t.nilai === '' ? null : t.nilai, target_akhir: t.nilai === '' ? null : t.nilai })),
        }));

        form.put('/mtc/laporan/target', { preserveScroll: true, onFinish: () => setKonfirmasi(false) });
    };

    const pesanError = Object.values(form.errors)[0];

    return (
        <form onSubmit={(e) => { e.preventDefault(); bisaEdit && !form.processing && setKonfirmasi(true); }} className={`${card} overflow-hidden`}>
            <div className="border-b border-slate-100 px-4 py-4 sm:px-5">
                <h2 className="text-base font-bold tracking-tight text-slate-900">Target downtime {BULAN[filters.bulan - 1]} {filters.tahun}</h2>
                <p className="mt-1 text-xs leading-5 text-slate-500">
                    Isi batas downtime <b>per hari kerja</b> (menit) untuk tiap zona. Hari yang melebihi angka ini diberi warna merah di laporan.
                    Total target sebulan dihitung otomatis dari hari kerja (Senin sampai Jumat, Sabtu dan Minggu libur). Kosongkan untuk menghapus target zona itu.
                </p>
            </div>

            <div className="divide-y divide-slate-100">
                {baris.map((b, i) => {
                    const v = form.data.target[i].nilai;

                    return (
                        <div key={b.zona} className="grid gap-3 px-4 py-4 sm:px-5 lg:grid-cols-[220px_auto_1fr] lg:items-center">
                            <p className="text-sm font-bold text-slate-800">Zona {b.zona} <span className="font-medium text-slate-400">- {b.divisi}</span></p>

                            <label className="text-[11px] font-medium text-slate-500">
                                Target per hari kerja (menit)
                                <input type="number" min="0" value={v} onChange={(e) => ubah(i, e.target.value)} disabled={!bisaEdit} className={`${inputCls} mt-1 block`} />
                            </label>

                            <p className="text-xs text-slate-500">
                                {v === '' ? <span className="text-slate-400">Belum ada target.</span> : <>Total sebulan ({hk} hari kerja): <b className="text-slate-700">{angka(Number(v) * hk)} menit</b></>}
                            </p>
                        </div>
                    );
                })}
            </div>

            {pesanError && <p className="border-t border-slate-100 px-5 py-3 text-xs font-medium text-rose-600">{pesanError}</p>}

            {bisaEdit && (
                <div className="flex justify-end border-t border-slate-100 bg-slate-50/60 px-4 py-3.5 sm:px-5">
                    <button type="submit" disabled={form.processing} className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-xs font-semibold text-white shadow-md shadow-blue-500/30 disabled:opacity-50">
                        <Save className="h-4 w-4" /> {form.processing ? 'Menyimpan...' : 'Simpan target'}
                    </button>
                </div>
            )}

            <KonfirmasiModal open={konfirmasi} judul="Simpan target?" pesan={`Target downtime ${BULAN[filters.bulan - 1]} ${filters.tahun} akan disimpan. Zona yang dikosongkan akan dihapus targetnya.`} loading={form.processing} onYa={kirim} onBatal={() => setKonfirmasi(false)} />
        </form>
    );
}

export default function Target(props) {
    const { filters } = props;

    const ganti = (patch) => router.get('/mtc/laporan/target', { ...filters, ...patch }, { replace: true, preserveScroll: true });

    return (
        <ProduksiLayout judul="Target Repair" tampilNotifikasi={false}>
            <Head title="Target Repair" />

            <div className="space-y-4 pb-2">
                <section className={`${card} flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5`}>
                    <div className="flex items-center gap-3.5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-500/30"><TargetIcon className="h-5 w-5" /></div>
                        <div>
                            <h1 className="text-lg font-bold tracking-tight text-slate-900">Target Repair</h1>
                            <p className="mt-0.5 text-xs text-slate-500">Target downtime per hari kerja tiap zona, jadi pembanding di Laporan Problem Mesin.</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <select className={selectCls} value={filters.bulan} onChange={(e) => ganti({ bulan: e.target.value })} aria-label="Bulan">
                            {BULAN.map((b, i) => <option key={b} value={i + 1}>{b}</option>)}
                        </select>
                        <input type="number" className={`${selectCls} w-24`} value={filters.tahun} min="2020" max="2100" onChange={(e) => e.target.value.length === 4 && ganti({ tahun: e.target.value })} aria-label="Tahun" />
                        <Link href="/mtc/laporan" className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700"><ArrowLeft className="h-4 w-4" /> Laporan</Link>
                    </div>
                </section>

                <FormTarget key={`${filters.tahun}-${filters.bulan}`} {...props} />
            </div>
        </ProduksiLayout>
    );
}