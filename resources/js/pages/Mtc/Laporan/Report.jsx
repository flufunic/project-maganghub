import React, { useEffect, useRef } from 'react';
import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Pencil } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';

const M4 = [['man', 'Man'], ['machine', 'Machine'], ['method', 'Method'], ['material', 'Material'], ['environment', 'Environment']];
const CM = [['cm_what', 'What'], ['cm_why', 'Why'], ['cm_where', 'Where'], ['cm_when', 'When'], ['cm_who', 'Who'], ['cm_how', 'How']];

const kartu = 'rounded-2xl border border-slate-200/70 bg-white p-3 shadow-sm';
const tombol = 'inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50';

const Bagian = ({ judul, className = '', children }) => (
    <section className={`${kartu} ${className}`}>
        <h2 className="mb-2 text-sm font-bold text-slate-900">{judul}</h2>
        {children}
    </section>
);

const Foto = ({ daftar, label }) =>
    daftar.length ? (
        <div className={`grid gap-2 ${daftar.length > 4 ? 'grid-cols-3' : daftar.length > 1 ? 'grid-cols-2' : ''}`}>
            {daftar.map((f) => (
                <a key={f.url} href={f.url} target="_blank" rel="noreferrer" className="overflow-hidden rounded-xl bg-slate-50">
                    <img src={f.url} alt={label} className={`w-full object-contain ${daftar.length > 4 ? 'h-20' : 'h-28'}`} />
                </a>
            ))}
        </div>
    ) : (
        <p className="rounded-xl bg-slate-50 py-5 text-center text-xs text-slate-400">Belum ada foto</p>
    );

const Aksi = ({ judul, warna, children }) => (
    <div className={`rounded-xl p-2.5 ${warna}`}>
        <h3 className="mb-2 text-xs font-bold">{judul}</h3>
        <div className="space-y-2 text-[13px] text-slate-700">{children}</div>
    </div>
);

export default function Report({ rrf, analisa: a }) {
    const halaman = useRef(null);

    // Kalau isinya lebih tinggi dari layar, perkecil sampai muat (khusus layar lebar).
    const paskan = () => {
        const el = halaman.current;
        if (!el) return;
        el.style.zoom = 1;
        if (window.innerWidth < 1024) return;
        const tersedia = window.innerHeight - (el.getBoundingClientRect().top + window.scrollY) - 72;
        el.style.zoom = Math.min(1, tersedia / el.offsetHeight);
    };

    useEffect(() => {
        paskan();
        window.addEventListener('resize', paskan);
        return () => window.removeEventListener('resize', paskan);
    });

    const cek = a.cek_4m ?? [];
    const baris = [...M4, ['', 'Lainnya']].flatMap(([kode, label]) =>
        cek.filter((c) => (c.kategori ?? '') === kode).map((c) => ({ ...c, label })));
    const why = [1, 2, 3, 4, 5].map((n) => [n, a[`why_${n}`]]).filter(([, t]) => t);
    const standar = baris.filter((c) => c.hasil === 'X' && c.std);
    const info = [['No RRF', rrf.rrf_no], ['Tanggal', rrf.tanggal], ['Line', rrf.line], ['Mesin', rrf.mesin], ['No mesin', rrf.mesin_no]];

    return (
        <ProduksiLayout judul="Report Analisa" tampilNotifikasi={false}>
            <Head title={`Report ${rrf.rrf_no ?? ''}`} />

            <div ref={halaman} onLoad={paskan} className="space-y-3">
                <div className="flex flex-wrap justify-end gap-2">
                    <Link href="/mtc/laporan" className={tombol}><ArrowLeft className="h-4 w-4" /> Laporan</Link>
                    <Link href={`/mtc/laporan/analisa/${rrf.id}`} className={tombol}><Pencil className="h-4 w-4" /> Lihat analisa</Link>
                    <a href={`/mtc/laporan/analisa/${rrf.id}/export`} className={tombol}><Download className="h-4 w-4" /> Download Excel</a>
                </div>

                <header className="overflow-hidden rounded-2xl border border-slate-200/70 bg-white text-slate-900 shadow-sm">
                    <div className="px-4 py-3">
                        <p className="text-xs text-slate-400">PT. Fuji Seat Indonesia · Problem Analysis dan Countermeasure Report</p>
                        <h1 className="mt-1 text-lg font-bold">{rrf.problem || '-'}</h1>
                    </div>
                    <dl className="grid grid-cols-2 gap-3 border-t border-slate-100 px-4 py-2 sm:grid-cols-5">
                        {info.map(([l, v]) => (
                            <div key={l}>
                                <dt className="text-[11px] text-slate-400">{l}</dt>
                                <dd className="break-words text-[13px] font-semibold">{v || '-'}</dd>
                            </div>
                        ))}
                    </dl>
                </header>

                <div className="grid gap-3 lg:grid-cols-[220px_1.5fr_1fr]">
                    <Bagian judul="1. Foto problem">
                        <Foto label="Foto problem" daftar={rrf.photos.filter((f) => f.tipe === 'before')} />
                    </Bagian>

                    <Bagian judul="2. Potensi penyebab masalah" className="overflow-x-auto">
                        <table className="w-full min-w-[420px] text-left text-[13px]">
                            <thead className="text-xs text-slate-400">
                                <tr>{['4M', 'Potensi penyebab', 'Standar', 'Aktual', 'Hasil'].map((h) => <th key={h} className="px-2 pb-2 font-semibold">{h}</th>)}</tr>
                            </thead>
                            <tbody className="text-slate-700">
                                {baris.map((c, i) => (
                                    <tr key={i} className="border-t border-slate-100">
                                        <td className="px-2 py-1.5 font-semibold">{c.label}</td>
                                        <td className="px-2">{c.potensi}</td>
                                        <td className="px-2">{c.std}</td>
                                        <td className="px-2">{c.act}</td>
                                        <td className="px-2">
                                            {c.hasil && <span className={`rounded-full px-2.5 py-1 text-[11px] font-bold ${c.hasil === 'X' ? 'bg-rose-50 text-rose-700' : 'bg-slate-100 text-slate-600'}`}>{c.hasil === 'X' ? 'NG' : 'OK'}</span>}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                        {!baris.length && <p className="py-6 text-center text-xs text-slate-400">Belum diisi</p>}
                    </Bagian>

                <Bagian judul="3. Why why analisa">
                    <ol className="space-y-2">
                        {why.map(([n, teks]) => (
                            <li key={n} className="flex items-start gap-3">
                                <span className="shrink-0 rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-bold text-slate-600">Why {n}</span>
                                <p className="whitespace-pre-wrap pt-0.5 text-[13px] text-slate-700">{teks}</p>
                            </li>
                        ))}
                    </ol>
                    <p className="mt-3 rounded-xl bg-slate-100 px-3.5 py-2.5 text-[13px] text-slate-800"><b>Akar masalah:</b> {a.root_cause || '-'}</p>
                </Bagian>
                </div>

                <div className="grid gap-3 lg:grid-cols-[1fr_260px]">
                <Bagian judul="4. Countermeasure">
                    <div className="grid gap-2 lg:grid-cols-3">
                        <Aksi judul="4.1 Temporary action" warna="bg-slate-50 text-slate-800">
                            <p className="whitespace-pre-wrap">{a.temporary_action || '-'}</p>
                        </Aksi>
                        <Aksi judul="4.2 Corrective action" warna="bg-slate-50 text-slate-800">
                            <p className="whitespace-pre-wrap">{rrf.counter_measure || '-'}</p>
                            <Foto label="Foto sesudah perbaikan" daftar={rrf.photos.filter((f) => f.tipe === 'after')} />
                        </Aksi>
                        <Aksi judul="4.3 Preventive action" warna="bg-slate-50 text-slate-800">
                            {CM.filter(([k]) => a[k]).map(([k, l]) => <p key={k} className="whitespace-pre-wrap"><b>{l}:</b> {a[k]}</p>)}
                            {a.pic_followup && <p><b>PIC follow up:</b> {a.pic_followup}</p>}
                            {a.target_selesai && <p><b>Target:</b> {a.target_selesai}</p>}
                        </Aksi>
                    </div>
                </Bagian>

                <Bagian judul="5. Potensi berulang">
                        <div className="space-y-1.5 text-[13px] text-slate-700">
                            <p><b>Occurrence:</b> <span className="capitalize">{a.jenis_problem || '-'}</span></p>
                            <p className="whitespace-pre-wrap"><b>Evaluasi:</b> {a.evaluasi || '-'}</p>
                            <p><b>Hasil:</b> {a.hasil ? (a.hasil === 'efektif' ? 'Efektif' : 'Belum efektif') : '-'}</p>
                            {standar.map((c, i) => <p key={i}><b>Standar {c.potensi}:</b> {c.std}</p>)}
                        </div>
                    </Bagian>
                </div>
            </div>
        </ProduksiLayout>
    );
}