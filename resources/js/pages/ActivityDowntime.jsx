import React from 'react';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const angka = (v) => Number(v || 0).toLocaleString('id-ID');

export default function ActivityDowntime({ tahun, data = {} }) {
    const baris = data.bulanan ?? [];

    return (
        <section className="rounded-3xl bg-white p-5 text-slate-700 ring-1 ring-sky-200/60">
            <div className="mb-3">
                <h3 className="text-sm font-extrabold text-slate-900">Activity Perbaikan Mesin {tahun}</h3>
                <p className="text-xs text-slate-400">Kaizen Effisiensi / Kualitas / Project</p>
            </div>

            {!baris.length ? <p className="py-10 text-center text-xs text-slate-400">Belum ada data.</p> : (
                <div className="overflow-x-auto">
                    <table className="w-full min-w-[1000px] border-collapse text-xs">
                        <thead className="bg-[#0b1a4d] text-white">
                            <tr>
                                {['No', 'Downtime', 'Bulan', 'Problem', 'Cause', 'Foto', 'Countermeasure', 'Ket.'].map((h) => (
                                    <th key={h} className="border border-slate-300 px-2 py-2">{h}</th>
                                ))}
                            </tr>
                        </thead>
                        <tbody className="[&_td]:border [&_td]:border-slate-200 [&_td]:px-2 [&_td]:py-2 [&_td]:align-middle">
                            {baris.map((r, i) => (
                                <tr key={r.rrf_id}>
                                    <td className="text-center">{i + 1}</td>
                                    <td className="whitespace-nowrap text-center font-bold text-slate-900">{angka(r.menit)} menit</td>
                                    <td className="whitespace-nowrap text-center">{BULAN[r.bulan - 1]} {tahun}</td>
                                    <td className="text-center font-semibold text-slate-800">
                                        {r.problem}
                                        <span className="block text-[10px] font-normal text-slate-400">{r.zona}</span>
                                    </td>
                                    <td className="w-[24%] whitespace-pre-line">{r.cause || '-'}</td>
                                    <td className="w-56">
                                        {r.foto.length ? (
                                            <div className="mx-auto flex w-[198px] flex-wrap justify-center gap-1.5">
                                                {r.foto.map((url) => (
                                                    <img key={url} src={url} alt="Foto problem" loading="lazy" className="h-24 w-24 rounded object-cover" />
                                                ))}
                                            </div>
                                        ) : <p className="text-center">-</p>}
                                    </td>
                                    <td className="w-[24%] whitespace-pre-line">{r.countermeasure || '-'}</td>
                                    <td className="whitespace-pre-line">{r.ket || ''}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </section>
    );
}