import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ExternalLink, History as HistoryIcon, Search, Wrench, X } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';

const card =
    'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';

const angka = (n) => Number(n ?? 0).toLocaleString('id-ID');

function Statistik({ label, nilai, satuan }) {
    return (
        <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-3">
            <p className="text-[11px] font-medium text-slate-400">{label}</p>
            <p className="mt-1 text-lg font-bold text-slate-900">
                {nilai ?? '-'}
                {nilai !== null && nilai !== undefined && satuan && <span className="ml-1 text-xs font-medium text-slate-400">{satuan}</span>}
            </p>
        </div>
    );
}

export default function History({ mesinList = [], terpilih = null, filters = {} }) {
    const [cari, setCari] = useState(filters.cari ?? '');

    const buka = (params) =>
        router.get('/mtc/laporan/history-mesin', params, { preserveState: true, preserveScroll: true, replace: true });

    const cariMesin = (e) => {
        e.preventDefault();
        buka({ cari, mesin: filters.mesin || undefined });
    };

    const pilih = (kunci) => buka({ cari: cari || undefined, mesin: kunci });

    return (
        <ProduksiLayout judul="History Mesin" tampilNotifikasi={false}>
            <Head title="History Mesin" />

            <div className="space-y-4 pb-2">
                {/* HEADER */}
                <section className={`${card} flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5`}>
                    <div className="flex min-w-0 items-center gap-3.5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-500/30">
                            <HistoryIcon className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h1 className="text-lg font-bold tracking-tight text-slate-900">History Mesin</h1>
                            <p className="mt-0.5 text-xs text-slate-500">Riwayat perbaikan tiap mesin dari RRF yang sudah terverifikasi.</p>
                        </div>
                    </div>

                    <Link
                        href="/mtc/laporan"
                        className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                    >
                        <ArrowLeft className="h-4 w-4" /> Laporan bulanan
                    </Link>
                </section>

                <div className="grid gap-4 lg:grid-cols-[340px_1fr]">
                    {/* DAFTAR MESIN */}
                    <section className={`${card} flex max-h-[78vh] flex-col overflow-hidden`}>
                        <form onSubmit={cariMesin} className="border-b border-slate-100 p-3">
                            <div className="relative">
                                <Search className="absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                                <input
                                    value={cari}
                                    onChange={(e) => setCari(e.target.value)}
                                    placeholder="Cari nomor mesin, line, divisi..."
                                    className="h-10 w-full rounded-xl border border-slate-200 bg-slate-50 pl-9 pr-9 text-xs text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10"
                                />
                                {cari && (
                                    <button
                                        type="button"
                                        onClick={() => {
                                            setCari('');
                                            buka({ mesin: filters.mesin || undefined });
                                        }}
                                        aria-label="Hapus pencarian"
                                        className="absolute right-2 top-1/2 flex h-6 w-6 -translate-y-1/2 cursor-pointer items-center justify-center rounded-md text-slate-400 hover:bg-slate-200"
                                    >
                                        <X className="h-3.5 w-3.5" />
                                    </button>
                                )}
                            </div>
                        </form>

                        <div className="min-h-0 flex-1 overflow-y-auto">
                            {mesinList.length === 0 ? (
                                <p className="px-4 py-12 text-center text-sm text-slate-400">Belum ada mesin dengan RRF terverifikasi.</p>
                            ) : (
                                <ul className="divide-y divide-slate-100">
                                    {mesinList.map((m) => {
                                        const aktif = filters.mesin === m.kunci;

                                        return (
                                            <li key={m.kunci}>
                                                <button
                                                    type="button"
                                                    onClick={() => pilih(m.kunci)}
                                                    className={`w-full cursor-pointer px-4 py-3 text-left transition hover:bg-blue-50/60 ${aktif ? 'bg-blue-50' : ''}`}
                                                >
                                                    <div className="flex items-start justify-between gap-2">
                                                        <p className="break-all text-xs font-bold text-slate-800">{m.mesin_no ?? 'Tanpa nomor mesin'}</p>
                                                        <span className="shrink-0 rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-blue-700">{m.kali}x</span>
                                                    </div>
                                                    <p className="mt-0.5 text-[11px] text-slate-500">{m.mesin ?? '-'}</p>
                                                    <p className="mt-0.5 text-[11px] text-slate-400">
                                                        {m.divisi} · {m.lokasi.join(', ') || '-'}
                                                    </p>
                                                    <p className="mt-1 text-[11px] text-slate-400">
                                                        {angka(m.menit)} menit · terakhir {m.terakhir}
                                                    </p>
                                                </button>
                                            </li>
                                        );
                                    })}
                                </ul>
                            )}
                        </div>
                    </section>

                    {/* RIWAYAT */}
                    <section className="min-w-0 space-y-4">
                        {!terpilih ? (
                            <div className={`${card} flex flex-col items-center px-4 py-20 text-center`}>
                                <div className="mb-3 flex h-12 w-12 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                    <Wrench className="h-6 w-6" />
                                </div>
                                <p className="font-semibold text-slate-700">Pilih mesin di sebelah kiri</p>
                                <p className="mt-1 max-w-xs text-sm text-slate-400">Riwayat perbaikan, downtime, dan part yang dipakai akan tampil di sini.</p>
                            </div>
                        ) : (
                            <>
                                <div className={`${card} p-4 sm:p-5`}>
                                    <h2 className="break-all text-base font-bold text-slate-900">{terpilih.mesin_no ?? 'Tanpa nomor mesin'}</h2>
                                    <p className="mt-0.5 text-xs text-slate-500">
                                        {terpilih.mesin ?? '-'} · {terpilih.divisi}
                                    </p>

                                    <div className="mt-4 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                        <Statistik label="Jumlah perbaikan" nilai={angka(terpilih.ringkasan.kali)} satuan="kali" />
                                        <Statistik label="Total downtime" nilai={angka(terpilih.ringkasan.menit)} satuan="menit" />
                                        <Statistik label="Rata-rata per kejadian" nilai={angka(terpilih.ringkasan.rata)} satuan="menit" />
                                        <Statistik label="Jarak antar kerusakan" nilai={terpilih.ringkasan.mtbf_hari !== null ? angka(terpilih.ringkasan.mtbf_hari) : null} satuan="hari" />
                                    </div>

                                    {terpilih.lokasi.length > 1 && (
                                        <div className="mt-4 flex items-start gap-2.5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                                            <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                                            <p>
                                                Nomor mesin ini tercatat di {terpilih.lokasi.length} line berbeda ({terpilih.lokasi.join(', ')}). Bisa jadi mesinnya
                                                dipindah, atau nomor mesinnya salah input di QMOS.
                                            </p>
                                        </div>
                                    )}
                                </div>

                                <ol className="space-y-3">
                                    {terpilih.kejadian.map((k) => (
                                        <li key={k.rrf_id} className={`${card} p-4 sm:p-5`}>
                                            <div className="flex flex-wrap items-start justify-between gap-2">
                                                <div>
                                                    <p className="text-sm font-bold text-slate-900">{k.problem}</p>
                                                    <p className="mt-0.5 text-[11px] text-slate-400">
                                                        {k.tanggal_tampil} · {k.lokasi || '-'} · Shift {k.shift || '-'}
                                                    </p>
                                                </div>
                                                <span className="rounded-full bg-blue-50 px-2.5 py-1 text-[11px] font-semibold text-blue-700">{angka(k.menit)} menit</span>
                                            </div>

                                            <div className="mt-3 grid gap-3 sm:grid-cols-2">
                                                <div>
                                                    <p className="text-[11px] font-medium text-slate-400">Cause</p>
                                                    <p className="mt-0.5 whitespace-pre-line text-xs leading-5 text-slate-600">{k.cause || '-'}</p>
                                                </div>
                                                <div>
                                                    <p className="text-[11px] font-medium text-slate-400">Countermeasure</p>
                                                    <p className="mt-0.5 whitespace-pre-line text-xs leading-5 text-slate-600">{k.counter_measure || '-'}</p>
                                                </div>
                                            </div>

                                            {k.parts.length > 0 && (
                                                <div className="mt-3 flex flex-wrap gap-1.5">
                                                    {k.parts.map((p, i) => (
                                                        <span key={i} className="rounded-md border border-amber-200 bg-amber-50 px-2 py-1 text-[11px] font-medium text-amber-800">
                                                            {p.part_name}
                                                            {p.model_type ? ` (${p.model_type})` : ''} x{p.qty}
                                                        </span>
                                                    ))}
                                                </div>
                                            )}

                                            <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                                                <div className="flex flex-wrap gap-1.5">
                                                    {k.photos.map((f, i) => (
                                                        <a key={i} href={f.url} target="_blank" rel="noreferrer" title={`Foto ${f.tipe}`} className="relative block h-14 w-14 overflow-hidden rounded-lg border border-slate-200">
                                                            <img src={f.url} alt={`Foto ${f.tipe}`} className="h-full w-full object-cover" />
                                                            <span className="absolute inset-x-0 bottom-0 bg-slate-900/60 text-center text-[9px] font-semibold text-white">{f.tipe}</span>
                                                        </a>
                                                    ))}
                                                </div>
                                                <div className="flex items-center gap-3 text-[11px] text-slate-500">
                                                    <span>PIC: <b className="text-slate-700">{k.pic || '-'}</b></span>
                                                    <Link href={`/mtc/rrf/${k.rrf_id}`} className="inline-flex items-center gap-1 font-semibold text-blue-600 hover:underline">
                                                        {k.rrf_no} <ExternalLink className="h-3 w-3" />
                                                    </Link>
                                                </div>
                                            </div>
                                        </li>
                                    ))}
                                </ol>
                            </>
                        )}
                    </section>
                </div>
            </div>
        </ProduksiLayout>
    );
}