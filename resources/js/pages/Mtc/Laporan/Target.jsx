import React, { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Save, Target as TargetIcon } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const card =
    'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const selectCls =
    'h-10 rounded-xl border border-slate-200 bg-slate-50 px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10';
const inputCls =
    'h-10 w-28 rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500';

const angka = (n) => Number(n ?? 0).toLocaleString('id-ID');

/** Modal konfirmasi "Apakah Anda yakin?" */
function KonfirmasiModal({ open, judul, pesan, teksYa = 'Ya, simpan', loading, onYa, onBatal }) {
    useEffect(() => {
        if (!open) return undefined;

        const onKey = (e) => {
            if (e.key === 'Escape' && !loading) onBatal();
        };

        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [open, loading, onBatal]);

    if (!open) return null;

    return (
        <div
            className="fixed inset-0 z-[200] flex items-center justify-center overflow-y-auto bg-slate-950/50 px-4 py-6 backdrop-blur-sm"
            onMouseDown={(e) => {
                if (e.target === e.currentTarget && !loading) onBatal();
            }}
        >
            <div
                role="alertdialog"
                aria-modal="true"
                aria-labelledby="konfirmasi-judul"
                aria-describedby="konfirmasi-pesan"
                className="w-full max-w-sm overflow-hidden rounded-3xl bg-white shadow-2xl shadow-slate-950/30"
            >
                <div className="px-6 pb-5 pt-8 text-center">
                    <div className="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-300/50">
                        <AlertTriangle className="h-7 w-7" />
                    </div>

                    <h3 id="konfirmasi-judul" className="mt-5 text-lg font-bold tracking-tight text-slate-900">
                        {judul}
                    </h3>
                    <p id="konfirmasi-pesan" className="mx-auto mt-2 max-w-xs text-sm leading-relaxed text-slate-500">
                        {pesan}
                    </p>
                </div>

                <div className="grid grid-cols-2 gap-3 border-t border-slate-100 bg-slate-50 px-6 py-4">
                    <button
                        type="button"
                        onClick={onBatal}
                        disabled={loading}
                        autoFocus
                        className="cursor-pointer rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-100 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        Batal
                    </button>

                    <button
                        type="button"
                        onClick={onYa}
                        disabled={loading}
                        className="inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-blue-500/30 transition hover:-translate-y-0.5 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-70 disabled:hover:translate-y-0"
                    >
                        {loading && <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />}
                        {loading ? 'Menyimpan...' : teksYa}
                    </button>
                </div>
            </div>
        </div>
    );
}

/** Sama dengan rumus di service: berubah rata dari awal (hari 1) ke akhir (hari terakhir). */
const hitungHarian = (awalIn, akhirIn, n) => {
    const awal = awalIn === '' || awalIn === null ? akhirIn : awalIn;
    const akhir = akhirIn === '' || akhirIn === null ? awalIn : akhirIn;

    if (awal === '' || awal === null || akhir === '' || akhir === null) return null;

    const a = Number(awal);
    const b = Number(akhir);

    if (Number.isNaN(a) || Number.isNaN(b)) return null;

    return Array.from({ length: n }, (_, i) => (n > 1 ? Math.round(a + ((b - a) * i) / (n - 1)) : a));
};

function FormTarget({ filters, baris, hariBulan, bisaEdit }) {
    const [konfirmasi, setKonfirmasi] = useState(false);

    const form = useForm({
        tahun: filters.tahun,
        bulan: filters.bulan,
        target: baris.map((b) => ({
            zona: b.zona,
            target_awal: b.target_awal ?? '',
            target_akhir: b.target_akhir ?? '',
        })),
    });

    const ubah = (i, field, value) =>
        form.setData(
            'target',
            form.data.target.map((t, idx) => (idx === i ? { ...t, [field]: value } : t))
        );

    // Submit form -> tampilkan modal konfirmasi dulu
    const simpan = (e) => {
        e.preventDefault();
        if (bisaEdit && !form.processing) setKonfirmasi(true);
    };

    // Klik "Ya, simpan" -> baru kirim ke server
    const kirim = () => {
        form.put('/mtc/laporan/target', {
            preserveScroll: true,
            onFinish: () => setKonfirmasi(false),
        });
    };

    const pesanError = Object.values(form.errors)[0];

    return (
        <form onSubmit={simpan} className={`${card} overflow-hidden`}>
            <div className="border-b border-slate-100 px-4 py-4 sm:px-5">
                <h2 className="text-base font-bold tracking-tight text-slate-900">
                    Target downtime {BULAN[filters.bulan - 1]} {filters.tahun}
                </h2>
                <p className="mt-1 text-xs leading-5 text-slate-500">
                    Isi target menit hari pertama dan hari terakhir bulan ini. Target hari-hari di antaranya dihitung rata. Contoh: 50 menit di
                    hari 1 dan 20 menit di hari {hariBulan} berarti target turun 1 menit tiap hari. Isi angka yang sama di keduanya kalau
                    targetnya tetap. Kosongkan keduanya untuk menghapus target zona itu.
                </p>
            </div>

            <div className="divide-y divide-slate-100">
                {baris.map((b, i) => {
                    const t = form.data.target[i];
                    const harian = hitungHarian(t.target_awal, t.target_akhir, hariBulan);

                    return (
                        <div key={b.zona} className="grid gap-3 px-4 py-4 sm:px-5 lg:grid-cols-[200px_auto_1fr] lg:items-center">
                            <p className="text-sm font-bold text-slate-800">
                                Zona {b.zona} <span className="font-medium text-slate-400">- {b.divisi}</span>
                            </p>

                            <div className="flex flex-wrap items-end gap-3">
                                <label className="text-[11px] font-medium text-slate-500">
                                    Hari 1 (menit)
                                    <input
                                        type="number"
                                        min="0"
                                        value={t.target_awal}
                                        onChange={(e) => ubah(i, 'target_awal', e.target.value)}
                                        disabled={!bisaEdit}
                                        className={`${inputCls} mt-1 block`}
                                    />
                                </label>
                                <label className="text-[11px] font-medium text-slate-500">
                                    Hari {hariBulan} (menit)
                                    <input
                                        type="number"
                                        min="0"
                                        value={t.target_akhir}
                                        onChange={(e) => ubah(i, 'target_akhir', e.target.value)}
                                        disabled={!bisaEdit}
                                        className={`${inputCls} mt-1 block`}
                                    />
                                </label>
                            </div>

                            <p className="text-xs text-slate-500">
                                {harian ? (
                                    <>
                                        Hari 1: <b className="text-slate-700">{harian[0]}</b> · hari {hariBulan}:{' '}
                                        <b className="text-slate-700">{harian[harian.length - 1]}</b> · total sebulan:{' '}
                                        <b className="text-slate-700">{angka(harian.reduce((a, c) => a + c, 0))} menit</b>
                                    </>
                                ) : (
                                    <span className="text-slate-400">Belum ada target.</span>
                                )}
                            </p>
                        </div>
                    );
                })}
            </div>

            {pesanError && <p className="border-t border-slate-100 px-5 py-3 text-xs font-medium text-rose-600">{pesanError}</p>}

            {bisaEdit && (
                <div className="flex justify-end border-t border-slate-100 bg-slate-50/60 px-4 py-3.5 sm:px-5">
                    <button
                        type="submit"
                        disabled={form.processing}
                        className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-xs font-semibold text-white shadow-md shadow-blue-500/30 transition hover:-translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        <Save className="h-4 w-4" />
                        {form.processing ? 'Menyimpan...' : 'Simpan target'}
                    </button>
                </div>
            )}

            <KonfirmasiModal
                open={konfirmasi}
                judul="Simpan target?"
                pesan={`Target downtime ${BULAN[filters.bulan - 1]} ${filters.tahun} akan disimpan. Zona yang kedua kolomnya dikosongkan akan dihapus targetnya.`}
                loading={form.processing}
                onYa={kirim}
                onBatal={() => setKonfirmasi(false)}
            />
        </form>
    );
}

export default function Target(props) {
    const { filters } = props;

    const ganti = (patch) =>
        router.get('/mtc/laporan/target', { ...filters, ...patch }, { replace: true, preserveScroll: true });

    return (
        <ProduksiLayout judul="Target Repair" tampilNotifikasi={false}>
            <Head title="Target Repair" />

            <div className="space-y-4 pb-2">
                <section className={`${card} flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5`}>
                    <div className="flex min-w-0 items-center gap-3.5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-500/30">
                            <TargetIcon className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h1 className="text-lg font-bold tracking-tight text-slate-900">Target Repair</h1>
                            <p className="mt-0.5 text-xs text-slate-500">Target downtime per zona, tampil sebagai pembanding di Laporan Problem Mesin.</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2">
                        <select className={selectCls} value={filters.bulan} onChange={(e) => ganti({ bulan: e.target.value })} aria-label="Bulan">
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
                            onChange={(e) => e.target.value.length === 4 && ganti({ tahun: e.target.value })}
                            aria-label="Tahun"
                        />
                        <Link
                            href="/mtc/laporan"
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                        >
                            <ArrowLeft className="h-4 w-4" /> Laporan
                        </Link>
                    </div>
                </section>

                {/* key = ganti bulan/tahun, form dimuat ulang dengan data bulan itu */}
                <FormTarget key={`${filters.tahun}-${filters.bulan}`} {...props} />
            </div>
        </ProduksiLayout>
    );
}