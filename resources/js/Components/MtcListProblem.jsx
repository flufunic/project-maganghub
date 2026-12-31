import React, { useState } from 'react';
import { Link } from '@inertiajs/react';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const angka = (v) => Number(v || 0).toLocaleString('id-ID');
const chip = (aktif) => `cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold ${aktif ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 text-slate-600'}`;

// tanggal dari server: "dd/mm/yyyy hh:mm"
const bulanDari = (a) => Number(String(a.tanggal).slice(3, 5));

/** Gabungkan problem yang sama per zona (sama dengan grafik Pareto). Wakil = kejadian yang sudah dianalisa, kalau belum ada yang terlama. */
function peringkat(baris, batas, lintasZona) {
    const grup = {};

    baris.forEach((a) => {
        const nama = String(a.problem).toLowerCase();
        const k = lintasZona ? nama : `${a.zona}|${nama}`;
        grup[k] ??= { total: 0, kali: 0, utama: a, zonaSet: new Set() };
        const g = grup[k];
        g.total += Number(a.menit) || 0;
        g.kali += 1;
        if (a.zona) g.zonaSet.add(a.zona);

        const lebihBaik = a.ada_analisa !== g.utama.ada_analisa ? a.ada_analisa : a.menit > g.utama.menit;
        if (lebihBaik) g.utama = a;
    });

    return Object.values(grup)
        .sort((a, b) => b.total - a.total || b.kali - a.kali)
        .slice(0, batas);
}

/** Satu kejadian terlama (seperti Activity di Excel); kali = berapa kali problem itu muncul di bulan tsb. */
function terlama(baris) {
    if (!baris.length) return [];

    const a = [...baris].sort((x, y) => y.menit - x.menit || Number(y.ada_analisa) - Number(x.ada_analisa))[0];
    const sama = (b) => b.zona === a.zona && String(b.problem).toLowerCase() === String(a.problem).toLowerCase();

    return [{ utama: a, total: a.menit, kali: baris.filter(sama).length }];
}

export default function ListProblem({ data, dataTahun, tahun, bulanLabel, mode, onMode }) {
    const [zona, setZona] = useState('semua');
    const sumber = mode === 'bulan' ? data : dataTahun;
    const semua = sumber ?? [];

    const daftarZona = [...new Set(semua.map((a) => a.zona).filter(Boolean))].sort();
    const z = daftarZona.includes(zona) ? zona : 'semua';
    const pilih = z === 'semua' ? semua : semua.filter((a) => a.zona === z);

    const top =
        mode === 'rekap'
            ? BULAN.flatMap((_, i) => terlama(pilih.filter((a) => bulanDari(a) === i + 1)))
            : peringkat(pilih, 10);

    const kolom = ['No', ...(mode === 'rekap' ? ['Bulan'] : []), 'Problem', mode === 'rekap' ? 'Downtime (menit)' : 'Total menit', 'Kali', mode === 'rekap' ? 'Kejadian' : 'Kejadian wakil', 'Cause', 'Counter measure', 'Sparepart', 'Foto', 'PIC', 'Analisa', 'Ket.'];

    return (
        <div>
            <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-3">
                <div className="flex flex-wrap gap-2">
                    {['semua', ...daftarZona].map((k) => (
                        <button key={k} type="button" onClick={() => setZona(k)} className={chip(z === k)}>
                            {k === 'semua' ? 'Semua' : `Zona ${k} - ${semua.find((x) => x.zona === k)?.divisi ?? ''}`}
                        </button>
                    ))}
                </div>
                <div className="flex flex-wrap gap-2">
                    {[['bulan', `10 besar ${bulanLabel}`], ['tahun', `10 besar ${tahun}`], ['rekap', 'Terbesar tiap bulan']].map(([k, l]) => (
                        <button key={k} type="button" onClick={() => onMode(k)} className={chip(mode === k)}>{l}</button>
                    ))}
                </div>
            </div>

            {sumber === undefined ? (
                <p className="px-4 py-16 text-center text-sm text-slate-400">Memuat data...</p>
            ) : !top.length ? (
                <p className="px-4 py-14 text-center text-sm text-slate-400">Belum ada data RRF terverifikasi pada periode ini.</p>
            ) : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[1200px] border-separate border-spacing-0">
                        <thead>
                            <tr>
                                {kolom.map((h) => (
                                    <th key={h} className="whitespace-nowrap bg-[#0b1a4d] px-3 py-3 text-left text-xs font-semibold text-white/90">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="align-top text-xs text-slate-600">
                            {top.map(({ utama: a, total, kali, zonaSet }, i) => (
                                <tr key={`${a.rrf_id}-${i}`} className="hover:bg-blue-50/40 [&>td]:border-b [&>td]:border-slate-100 [&>td]:px-3 [&>td]:py-2.5">
                                    <td>{i + 1}</td>
                                    {mode === 'rekap' && <td className="whitespace-nowrap font-semibold">{BULAN[bulanDari(a) - 1]}</td>}
                                    <td className="min-w-[170px] font-semibold text-slate-800">
                                        {a.problem}
                                        <span className="block text-[11px] font-normal text-slate-400">Zona {zonaSet ? [...zonaSet].sort().join(' & ') : a.zona} · {a.divisi}</span>
                                    </td>
                                    <td className="font-bold text-slate-800">{angka(total)}</td>
                                    <td>{kali}x</td>
                                    <td className="whitespace-nowrap">
                                        {a.tanggal} · {angka(a.menit)} mnt<br />{a.line || '-'}<br />
                                        <Link href={`/mtc/rrf/${a.rrf_id}`} className="font-semibold text-blue-600">{a.rrf_no}</Link>
                                    </td>
                                    <td className="min-w-[180px] whitespace-pre-line">{a.root_cause || '-'}</td>
                                    <td className="min-w-[180px] whitespace-pre-line">{a.counter_measure || '-'}</td>
                                    <td>{a.parts.length ? a.parts.map((p, n) => <div key={n}>{p.part_name} ×{p.qty}</div>) : '-'}</td>
                                    <td>
                                        <div className="flex gap-1.5">
                                            {['before'].map((tipe) => {
                                                const f = a.photos.find((p) => p.tipe === tipe);

                                                return f ? (
                                                    <a key={tipe} href={f.url} target="_blank" rel="noreferrer" className="text-center text-[10px] text-slate-400">
                                                        <img src={f.url} alt={tipe} loading="lazy" className="h-12 w-12 rounded-lg object-cover" />
                                                    </a>
                                                ) : null;
                                            })}
                                            {!a.photos.some((p) => p.tipe === 'before') && '-'}
                                        </div>
                                    </td>
                                    <td>{a.pic_followup || a.pic || '-'}</td>
                                    <td className="whitespace-nowrap">
                                        <span className={`block font-semibold ${a.ada_analisa ? 'text-emerald-700' : 'text-rose-600'}`}>
                                            {a.ada_analisa ? a.hasil || 'Sudah dianalisa' : 'Belum dianalisa'}
                                        </span>
                                        <Link href={`/mtc/laporan/analisa/${a.rrf_id}`} className="mt-1 block font-semibold text-blue-600">{a.ada_analisa ? 'Lihat analisa' : 'Isi analisa'}</Link>
                                        {a.ada_analisa && (
                                            <>
                                                <Link href={`/mtc/laporan/analisa/${a.rrf_id}/report`} className="mt-1 block font-semibold text-indigo-600">Lihat Report</Link>
                                                <a href={`/mtc/laporan/analisa/${a.rrf_id}/export`} className="mt-1 block font-semibold text-emerald-700">Download Excel</a>
                                            </>
                                        )}
                                    </td>
                                    <td className="min-w-[140px] whitespace-pre-line">{a.ket || '-'}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </div>
    );
}