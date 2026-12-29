import React, { useEffect, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Save, X } from 'lucide-react';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const hariKerja = (tahun, bulan) =>
    Array.from({ length: new Date(tahun, bulan, 0).getDate() }, (_, i) => new Date(tahun, bulan - 1, i + 1).getDay())
        .filter((d) => d !== 0 && d !== 6).length;

function Isi({ filters, baris, bisaEdit, onTutup }) {
    const [yakin, setYakin] = useState(false);
    const form = useForm({
        tahun: filters.tahun,
        bulan: filters.bulan,
        target: baris.map((b) => ({
            zona: b.zona,
            nilai: b.target_awal == null && b.target_akhir == null ? '' : Math.round((Number(b.target_awal ?? b.target_akhir) + Number(b.target_akhir ?? b.target_awal)) / 2),
        })),
    });

    const ubah = (i, v) => form.setData('target', form.data.target.map((t, n) => (n === i ? { ...t, nilai: v } : t)));

    const simpan = (e) => {
        e.preventDefault();
        setYakin(true);
    };

    const kirim = () => {
        form.transform((d) => ({
            ...d,
            target: d.target.map((t) => {
                const v = t.nilai === '' ? null : t.nilai;
                return { zona: t.zona, target_awal: v, target_akhir: v };
            }),
        }));

        form.put('/mtc/laporan/target', {
            preserveState: true,
            preserveScroll: true,
            onSuccess: onTutup,
            onFinish: () => setYakin(false),
        });
    };

    return (
        <form onSubmit={simpan}>
            <div className="divide-y divide-slate-100">
                {baris.map((b, i) => {
                    const v = form.data.target[i].nilai;
                    const hk = b.hari_kerja ?? hariKerja(filters.tahun, filters.bulan);
                    return (
                        <div key={b.zona} className="grid items-center gap-3 py-3 sm:grid-cols-[1fr_auto_1fr]">
                            <p className="text-sm font-bold text-slate-800">Zona {b.zona} <span className="font-medium text-slate-400">- {b.divisi}</span></p>
                            <label className="text-[11px] font-medium text-slate-500">
                                Target per hari kerja (menit)
                                <input type="number" min="0" value={v} disabled={!bisaEdit} onChange={(e) => ubah(i, e.target.value)} placeholder={b.default}
                                    className="mt-1 block h-10 w-32 rounded-xl border border-slate-200 bg-slate-50 px-3 text-sm disabled:opacity-60" />
                            </label>
                            <p className="text-xs text-slate-500">
                                {v === '' ? 'Pakai default: ' : ''}Total sebulan ({hk} hari kerja): <b>{(Number(v === '' ? b.default : v) * hk).toLocaleString('id-ID')} menit</b>
                            </p>
                        </div>
                    );
                })}
            </div>

            {Object.values(form.errors)[0] && <p className="text-xs text-rose-600">{Object.values(form.errors)[0]}</p>}

            {bisaEdit && (
                <div className="mt-4 flex justify-end">
                    <button type="submit" disabled={form.processing} className="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl bg-blue-600 px-4 text-xs font-semibold text-white disabled:opacity-50">
                        <Save className="h-3.5 w-3.5" /> {form.processing ? 'Menyimpan...' : 'Simpan target'}
                    </button>
                </div>
            )}
            {yakin && (
                <div className="fixed inset-0 z-[210] flex items-center justify-center bg-slate-950/50 px-4">
                    <div role="alertdialog" aria-modal="true" className="w-full max-w-sm rounded-3xl bg-white p-6 text-center shadow-2xl">
                        <h3 className="text-base font-bold text-slate-900">Apakah yakin ingin menyimpan?</h3>
                        <p className="mt-2 text-xs text-slate-500">Zona yang dikosongkan akan memakai target default.</p>
                        <div className="mt-5 grid grid-cols-2 gap-3">
                            <button type="button" autoFocus onClick={() => setYakin(false)} disabled={form.processing}
                                className="cursor-pointer rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50">
                                Batal
                            </button>
                            <button type="button" onClick={kirim} disabled={form.processing}
                                className="cursor-pointer rounded-xl bg-blue-600 px-4 py-2.5 text-sm font-semibold text-white disabled:opacity-60">
                                {form.processing ? 'Menyimpan...' : 'Ya, simpan'}
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </form>
    );
}

export default function TargetPopup({ filters, baris, bisaEdit, onTutup }) {
    const [siap, setSiap] = useState(false);

    useEffect(() => {
        router.reload({ only: ['targetBaris'], onSuccess: () => setSiap(true) });
    }, []);

    return (
        <div className="fixed inset-0 z-[200] flex items-center justify-center bg-slate-950/50 px-4 py-6 backdrop-blur-sm" onMouseDown={(e) => e.target === e.currentTarget && onTutup()}>
            <div className="max-h-full w-full max-w-2xl overflow-y-auto rounded-3xl bg-white p-5 shadow-2xl">
                <div className="flex items-center justify-between">
                    <h3 className="text-sm font-bold text-slate-900">Target downtime {BULAN[filters.bulan - 1]} {filters.tahun}</h3>
                    <button type="button" onClick={onTutup} className="cursor-pointer text-slate-400" aria-label="Tutup"><X className="h-4 w-4" /></button>
                </div>
                <p className="mb-2 mt-1 text-xs leading-5 text-slate-500">Batas downtime per hari kerja (menit) tiap zona. Total sebulan mengikuti hari libur di Pengaturan Weekly. Kosongkan untuk kembali ke default.</p>

                {siap && baris
                    ? <Isi filters={filters} baris={baris} bisaEdit={bisaEdit} onTutup={onTutup} />
                    : <p className="py-8 text-center text-xs text-slate-400">Memuat...</p>}
            </div>
        </div>
    );
}