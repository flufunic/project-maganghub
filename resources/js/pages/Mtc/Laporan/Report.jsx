import React from 'react';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Pencil } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';

const urlKembali = () => sessionStorage.getItem('laporanKembali') || '/mtc/laporan?tab=list';

const M4 = [['man', 'Man'], ['machine', 'Machine'], ['method', 'Method'], ['material', 'Material'], ['environment', 'Environment'], ['', 'Lainnya']];
const tombol = 'inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50';

const Bagian = ({ judul, className = '', children }) => (
    <section className={`rounded-2xl border border-slate-200/70 bg-white p-3 shadow-sm ${className}`}>
        <h2 className="mb-2 text-sm font-bold text-slate-900">{judul}</h2>
        <div className="space-y-2 text-[13px] text-slate-700">{children}</div>
    </section>
);

const Teks = ({ children }) => (children ? <p className="whitespace-pre-wrap break-words">{children}</p> : null);

const Foto = ({ daftar = [] }) => (
    <div className="grid grid-cols-2 gap-2">
        {daftar.map((f) => (
            <figure key={f.url}>
                <a href={f.url} target="_blank" rel="noreferrer"><img src={f.url} alt={f.ket || 'Foto'} className="h-32 w-full rounded-lg bg-slate-50 object-contain" /></a>
                {f.ket && <figcaption className="mt-1 whitespace-pre-wrap text-xs text-slate-600">{f.ket}</figcaption>}
            </figure>
        ))}
    </div>
);

export default function Report({ rrf, analisa: a }) {
    const cek = a.cek_4m ?? [];
    const baris = M4.flatMap(([kode, label]) => cek.filter((c) => (c.kategori ?? '') === kode).map((c) => ({ ...c, label })));
    const info = [['No NG internal', rrf.rrf_no], ['Tanggal', rrf.tanggal], ['Customer', rrf.customer], ['Problem', rrf.problem], ['Part name', a.part_name], ['Part no', a.part_no]];

    return (
        <ProduksiLayout judul="Report Analisa" tampilNotifikasi={false}>
            <Head title={`Report ${rrf.rrf_no ?? ''}`} />

            <div className="space-y-3">
                <div className="flex flex-wrap justify-end gap-2 print:hidden">
                    <Link href={urlKembali()} className={tombol}><ArrowLeft className="h-4 w-4" /> Laporan</Link>
                    <Link href={`/mtc/laporan/analisa/${rrf.id}`} className={tombol}><Pencil className="h-4 w-4" /> Lihat analisa</Link>
                    <a href={`/mtc/laporan/analisa/${rrf.id}/export`} className={tombol}><Download className="h-4 w-4" /> Download Excel</a>
                </div>

                <header className="rounded-2xl border border-slate-200/70 bg-white shadow-sm">
                    <h1 className="border-b border-slate-100 px-4 py-3 text-center text-base font-bold text-slate-900">
                        Problem Analysis dan Countermeasure Report NG Internal
                        <span className="block text-xs font-normal text-slate-500">PT. Fuji Seat Indonesia</span>
                    </h1>
                    <dl className="grid gap-x-6 gap-y-2 px-4 py-3 sm:grid-cols-2 lg:grid-cols-3">
                        {info.map(([l, v]) => (
                            <div key={l}>
                                <dt className="text-[11px] text-slate-400">{l}</dt>
                                <dd className="break-words text-[13px] font-semibold text-slate-800">{v || '-'}</dd>
                            </div>
                        ))}
                    </dl>
                </header>

                <div className="grid gap-3 lg:grid-cols-[240px_1.5fr_1fr]">
                    <Bagian judul="1. Foto problem">
                        <p className="font-semibold">{rrf.problem}</p>
                        <Foto daftar={rrf.photos.filter((f) => f.tipe === 'before')} />
                    </Bagian>

                    <Bagian judul="2. Potensi penyebab masalah" className="overflow-x-auto">
                        <table className="w-full min-w-[420px] text-left">
                            <thead className="text-xs text-slate-400">
                                <tr>{['4M', 'No', 'Potensi penyebab', 'Standar', 'Aktual', 'Judge'].map((h) => <th key={h} className="px-1.5 pb-2 font-semibold">{h}</th>)}</tr>
                            </thead>
                            <tbody>
                                {baris.map((c, i) => (
                                    <tr key={i} className={`border-t border-slate-100 ${c.hasil === 'X' ? 'bg-yellow-100' : ''}`}>
                                        <td className="px-1.5 py-1.5 font-semibold">{c.label}</td>
                                        <td className="px-1.5">{i + 1}</td>
                                        <td className="px-1.5">{c.potensi}</td>
                                        <td className="px-1.5">{c.std}</td>
                                        <td className="px-1.5">{c.act}</td>
                                        <td className={`px-1.5 font-bold ${c.hasil === 'X' ? 'text-rose-600' : ''}`}>{c.hasil === 'X' ? 'NG' : c.hasil ? 'OK' : ''}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </Bagian>

                    <Bagian judul="3. Why why analisa">
                        {[1, 2, 3, 4, 5].map((n) => (
                            <p key={n} className="border-b border-slate-100 pb-1.5"><b>Why {n}</b> <span className="ml-2">{a[`why_${n}`]}</span></p>
                        ))}
                        <p><b>Akar masalah:</b> {a.root_cause || '-'}</p>
                    </Bagian>
                </div>

                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
                    <Bagian judul="4.1 Temporary action">
                        <Teks>{rrf.counter_measure}</Teks>
                        <Foto daftar={rrf.photos.filter((f) => f.tipe === 'after')} />
                    </Bagian>
                    <Bagian judul="4.2 Corrective action">
                        <Teks>{a.corrective_text}</Teks>
                        <Foto daftar={a.corrective} />
                    </Bagian>
                    <Bagian judul="4.3 Preventive action">
                        <Teks>{a.preventive_text}</Teks>
                        <Foto daftar={a.preventive_foto} />
                    </Bagian>
                    <Bagian judul="5. Potensi berulang">
                        <Teks>{a.berulang_text}</Teks>
                        <Foto daftar={a.berulang_foto} />
                        {cek.filter((c) => c.hasil === 'X' && c.std).map((c, i) => <p key={i}><b>Standar {c.potensi}:</b> {c.std}</p>)}
                    </Bagian>
                </div>
            </div>
        </ProduksiLayout>
    );
}
