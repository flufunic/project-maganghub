import React, { useEffect, useState } from 'react';
import { ImagePlus, Trash2 } from 'lucide-react';

const card = 'rounded-2xl border border-slate-200/70 bg-white p-4 shadow-sm sm:p-5';
const input = 'w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700 outline-none focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10 disabled:bg-slate-100 disabled:text-slate-500';
const MAKS = 5;
const MAKS_BYTE = 4 * 1024 * 1024;

function Gambar({ item }) {
    const [url, setUrl] = useState(item.url);

    useEffect(() => {
        if (!item.file) {
            setUrl(item.url);
            return undefined;
        }
        const u = URL.createObjectURL(item.file);
        setUrl(u);
        return () => URL.revokeObjectURL(u);
    }, [item.file, item.url]);

    return <img src={url} alt={item.ket || 'Lampiran'} className="h-36 w-full rounded-lg bg-slate-50 object-contain" />;
}

/** Drag and drop atau klik, maksimal 5 gambar, tiap gambar punya penjelasan. */
function Unggah({ daftar, onChange, disabled, error }) {
    const [aktif, setAktif] = useState(false);
    const [pesan, setPesan] = useState('');
    const list = Array.isArray(daftar) ? daftar : [];

    const tambah = (files) => {
        const cocok = [...files].filter((f) => ['image/jpeg', 'image/png'].includes(f.type) && f.size <= MAKS_BYTE);
        const muat = cocok.slice(0, MAKS - list.length);
        setPesan(muat.length < files.length ? `Sebagian gambar dilewati. Hanya JPG/PNG, maksimal 4 MB, total ${MAKS} gambar.` : '');
        onChange([...list, ...muat.map((file) => ({ file, ket: '' }))]);
    };

    return (
        <div className="space-y-3">
            {!disabled && list.length < MAKS && (
                <label
                    onDragOver={(e) => { e.preventDefault(); setAktif(true); }}
                    onDragLeave={() => setAktif(false)}
                    onDrop={(e) => { e.preventDefault(); setAktif(false); tambah(e.dataTransfer.files); }}
                    className={`flex cursor-pointer flex-col items-center gap-1.5 rounded-xl border-2 border-dashed px-3 py-6 text-center text-xs focus-within:border-blue-500 ${aktif ? 'border-blue-500 bg-blue-50 text-blue-700' : 'border-slate-200 text-slate-500 hover:border-blue-300'}`}
                >
                    <ImagePlus className="h-6 w-6" />
                    Tarik gambar ke sini atau klik untuk memilih ({list.length}/{MAKS})
                    <input type="file" accept="image/jpeg,image/png" multiple className="sr-only" onChange={(e) => { tambah(e.target.files); e.target.value = ''; }} />
                </label>
            )}
            {(pesan || error) && <p className="text-xs font-medium text-rose-600">{pesan || error}</p>}

            {list.length > 0 && (
                <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    {list.map((item, i) => (
                        <div key={item.path ?? `${item.file.name}-${item.file.lastModified}-${i}`} className="space-y-2 rounded-xl border border-slate-200 p-2">
                            <Gambar item={item} />
                            <textarea rows={2} placeholder="Penjelasan gambar" value={item.ket ?? ''} disabled={disabled} onChange={(e) => onChange(list.map((x, n) => (n === i ? { ...x, ket: e.target.value } : x)))} className={input} />
                            {!disabled && (
                                <button type="button" onClick={() => onChange(list.filter((_, n) => n !== i))} className="inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-semibold text-rose-600 hover:bg-rose-50">
                                    <Trash2 className="h-3.5 w-3.5" /> Hapus gambar
                                </button>
                            )}
                        </div>
                    ))}
                </div>
            )}
        </div>
    );
}

export default function BagianReport({ form, disabled }) {
    const { data, setData, errors } = form;
    const galat = (k) => Object.entries(errors).find(([n]) => n === k || n.startsWith(`${k}.`))?.[1];

    const bagian = (judul, foto, teks) => (
        <section className={`${card} space-y-3`}>
            <h2 className="text-sm font-bold text-slate-900">{judul}</h2>
            {teks && <textarea rows={3} aria-label={judul} placeholder="Tulis penjelasan" value={data[teks] ?? ''} disabled={disabled} onChange={(e) => setData(teks, e.target.value)} className={input} />}
            <Unggah daftar={data[foto]} disabled={disabled} error={galat(foto)} onChange={(v) => setData(foto, v)} />
        </section>
    );

    return (
        <>
            <section className={`${card} grid gap-4 sm:grid-cols-2`}>
                {[['part_name', 'Part name'], ['part_no', 'Part no']].map(([k, label]) => (
                    <label key={k} className="block text-xs font-semibold text-slate-600">
                        {label}
                        <input value={data[k] ?? ''} disabled={disabled} onChange={(e) => setData(k, e.target.value)} className={`${input} mt-1.5 font-normal`} />
                    </label>
                ))}
            </section>
            {bagian('Corrective action', 'corrective', 'corrective_text')}
            {bagian('Preventive action', 'preventive_foto', 'preventive_text')}
            {bagian('Potensi berulang', 'berulang_foto', 'berulang_text')}
        </>
    );
}
