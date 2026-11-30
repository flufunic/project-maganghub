import React, { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, Save, Search } from 'lucide-react';


import ProduksiLayout from '../../../Components/ProduksiLayout';

const card =
    'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const inputCls =
    'w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500';

const JENIS = [['baru', 'Baru'], ['berulang', 'Berulang']];
const FAKTOR = [['internal', 'Internal'], ['eksternal', 'Eksternal']];
const M4 = [['man', 'Man'], ['machine', 'Machine'], ['material', 'Material'], ['method', 'Method'], ['environment', 'Environment']];
const HASIL = [['efektif', 'Efektif'], ['belum_efektif', 'Belum efektif']];

const CM = [
    ['cm_what', 'What (apa yang dilakukan)'],
    ['cm_why', 'Why (kenapa dilakukan)'],
    ['cm_where', 'Where (di mana)'],
    ['cm_when', 'When (kapan)'],
    ['cm_who', 'Who (siapa)'],
    ['cm_how', 'How (bagaimana)'],
];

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

function Seksi({ judul, deskripsi, children }) {
    return (
        <section className={`${card} p-4 sm:p-5`}>
            <h2 className="text-sm font-bold text-slate-900">{judul}</h2>
            {deskripsi && <p className="mt-0.5 text-xs text-slate-400">{deskripsi}</p>}
            <div className="mt-4 space-y-4">{children}</div>
        </section>
    );
}

function Field({ label, error, children }) {
    return (
        <div>
            <label className="mb-1.5 block text-xs font-semibold text-slate-600">{label}</label>
            {children}
            {error && <p className="mt-1 text-xs font-medium text-rose-600">{error}</p>}
        </div>
    );
}

/** Pilihan satu dari beberapa; klik lagi untuk mengosongkan. */
function Pilihan({ nilai, opsi, onChange, disabled }) {
    return (
        <div className="flex flex-wrap gap-2">
            {opsi.map(([kode, label]) => {
                const aktif = nilai === kode;

                return (
                    <button
                        key={kode}
                        type="button"
                        disabled={disabled}
                        onClick={() => onChange(aktif ? '' : kode)}
                        className={`cursor-pointer rounded-xl border px-3.5 py-2 text-xs font-semibold transition disabled:cursor-not-allowed ${
                            aktif
                                ? 'border-blue-500 bg-blue-50 text-blue-700'
                                : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50'
                        } ${disabled && !aktif ? 'opacity-50' : ''}`}
                    >
                        {label}
                    </button>
                );
            })}
        </div>
    );
}

const Info = ({ label, value }) => (
    <div className="rounded-xl border border-slate-100 bg-slate-50/80 p-3">
        <p className="text-[11px] font-medium text-slate-400">{label}</p>
        <p className="mt-1 whitespace-pre-wrap break-words text-[13px] font-semibold leading-5 text-slate-700">{value || '-'}</p>
    </div>
);

export default function Analisa({ rrf, analisa, ada, pernah, bisaEdit }) {
    const [konfirmasi, setKonfirmasi] = useState(false);

    const form = useForm({
        ...Object.fromEntries(Object.entries(analisa).map(([k, v]) => [k, v ?? ''])),
        // Belum pernah diisi: sarankan Baru/Berulang dari riwayat mesin
        jenis_problem: analisa.jenis_problem ?? (ada ? '' : pernah > 0 ? 'berulang' : 'baru'),
    });

    const { data, setData, errors } = form;
    const set = (k) => (e) => setData(k, e.target.value);

    // Submit form -> tampilkan modal konfirmasi dulu
    const simpan = (e) => {
        e.preventDefault();
        if (bisaEdit && !form.processing) setKonfirmasi(true);
    };

    // Klik "Ya, simpan" -> baru kirim ke server
    const kirim = () => {
        form.put(`/mtc/laporan/analisa/${rrf.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                // bulan & tahun diambil dari tanggal RRF (format d/m/Y), supaya
                // Laporan terbuka di periode yang benar
                const m = String(rrf.tanggal ?? '').match(/(\d{2})\/(\d{2})\/(\d{4})/);

                router.visit('/mtc/laporan', {
                    data: {
                        tab: 'activity',
                        ...(m ? { bulan: Number(m[2]), tahun: m[3] } : {}),
                    },
                });
            },
            onFinish: () => setKonfirmasi(false),
        });
    };

    return (
        <ProduksiLayout judul="Analisa Problem" tampilNotifikasi={false}>
            <Head title={`Analisa ${rrf.rrf_no ?? ''}`} />

            <form onSubmit={simpan} className="space-y-4 pb-2">
                {/* HEADER */}
                <section className={`${card} flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5`}>
                    <div className="flex min-w-0 items-center gap-3.5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-500/30">
                            <Search className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h1 className="text-lg font-bold tracking-tight text-slate-900">Analisa Problem</h1>
                            <p className="mt-0.5 text-xs text-slate-500">
                                {rrf.rrf_no} · {ada ? 'sudah ada analisa' : 'belum ada analisa'}
                                {!bisaEdit && ' · hanya lihat'}
                            </p>
                        </div>
                    </div>

                    <Link
                        href="/mtc/laporan"
                        className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                    >
                        <ArrowLeft className="h-4 w-4" /> Laporan
                    </Link>
                </section>

                {/* DATA RRF */}
                <Seksi judul="Data dari RRF" deskripsi="Referensi, tidak bisa diubah di sini.">
                    <div className="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-3">
                        <Info label="Tanggal permintaan" value={rrf.tanggal} />
                        <Info label="Mesin" value={rrf.mesin} />
                        <Info label="Nomor mesin" value={rrf.mesin_no} />
                        <Info label="Lokasi / line" value={rrf.lokasi} />
                        <Info label="Problem" value={rrf.problem} />
                        <Info label="Downtime" value={rrf.menit !== null ? `${rrf.menit} menit` : '-'} />
                        <Info label="Cause (dari RRF)" value={rrf.cause} />
                        <Info label="Countermeasure (dari RRF)" value={rrf.counter_measure} />
                        <Info label="PIC MTC" value={rrf.pic} />
                    </div>

                    {rrf.photos.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {rrf.photos.map((f, i) => (
                                <a key={i} href={f.url} target="_blank" rel="noreferrer" className="relative block h-20 w-20 overflow-hidden rounded-xl border border-slate-200">
                                    <img src={f.url} alt={`Foto ${f.tipe}`} className="h-full w-full object-cover" />
                                    <span className="absolute inset-x-0 bottom-0 bg-slate-900/60 text-center text-[10px] font-semibold text-white">{f.tipe}</span>
                                </a>
                            ))}
                        </div>
                    )}
                </Seksi>

                {pernah > 0 && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800">
                        <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0" />
                        <p>Problem yang sama sudah terjadi {pernah} kali pada mesin ini dalam 90 hari terakhir, jadi ini tergolong problem berulang.</p>
                    </div>
                )}

                {/* KLASIFIKASI */}
                <Seksi judul="Klasifikasi" deskripsi="Baru/berulang terisi otomatis dari riwayat mesin, bisa diubah.">
                    <Field label="Jenis problem" error={errors.jenis_problem}>
                        <Pilihan nilai={data.jenis_problem} opsi={JENIS} onChange={(v) => setData('jenis_problem', v)} disabled={!bisaEdit} />
                    </Field>
                    <Field label="Faktor" error={errors.faktor}>
                        <Pilihan nilai={data.faktor} opsi={FAKTOR} onChange={(v) => setData('faktor', v)} disabled={!bisaEdit} />
                    </Field>
                    <Field label="Kategori 4M + 1E" error={errors.kategori_4m}>
                        <Pilihan nilai={data.kategori_4m} opsi={M4} onChange={(v) => setData('kategori_4m', v)} disabled={!bisaEdit} />
                    </Field>
                    <Field label="Temporary action (tindakan sementara)" error={errors.temporary_action}>
                        <textarea rows={2} value={data.temporary_action} onChange={set('temporary_action')} disabled={!bisaEdit} className={inputCls} />
                    </Field>
                </Seksi>

                {/* 5 WHY */}
                <Seksi judul="Analisa 5 Why" deskripsi="Tanyakan 'kenapa' berulang sampai ketemu akar masalah. Kosongkan tingkat yang tidak perlu.">
                    {[1, 2, 3, 4, 5].map((n) => (
                        <Field key={n} label={`Why ${n}`} error={errors[`why_${n}`]}>
                            <textarea
                                rows={2}
                                value={data[`why_${n}`]}
                                onChange={set(`why_${n}`)}
                                disabled={!bisaEdit}
                                placeholder={n === 1 ? 'Kenapa problem ini terjadi?' : `Kenapa jawaban Why ${n - 1} terjadi?`}
                                className={inputCls}
                            />
                        </Field>
                    ))}
                    <Field label="Akar masalah (root cause)" error={errors.root_cause}>
                        <textarea rows={2} value={data.root_cause} onChange={set('root_cause')} disabled={!bisaEdit} className={inputCls} />
                    </Field>
                </Seksi>

                {/* 5W+1H */}
                <Seksi judul="Countermeasure 5W + 1H" deskripsi="Tindakan perbaikan permanen untuk mencegah problem berulang.">
                    <div className="grid gap-4 sm:grid-cols-2">
                        {CM.map(([k, label]) => (
                            <Field key={k} label={label} error={errors[k]}>
                                <textarea rows={2} value={data[k]} onChange={set(k)} disabled={!bisaEdit} className={inputCls} />
                            </Field>
                        ))}
                    </div>
                </Seksi>

                {/* TINDAK LANJUT */}
                <Seksi judul="Tindak lanjut & evaluasi">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="PIC tindak lanjut" error={errors.pic_followup}>
                            <input value={data.pic_followup} onChange={set('pic_followup')} disabled={!bisaEdit} className={inputCls} />
                        </Field>
                        <Field label="Target selesai" error={errors.target_selesai}>
                            <input type="date" value={data.target_selesai} onChange={set('target_selesai')} disabled={!bisaEdit} className={inputCls} />
                        </Field>
                    </div>
                    <Field label="Evaluasi hasil" error={errors.evaluasi}>
                        <textarea rows={3} value={data.evaluasi} onChange={set('evaluasi')} disabled={!bisaEdit} className={inputCls} />
                    </Field>
                    <Field label="Hasil" error={errors.hasil}>
                        <Pilihan nilai={data.hasil} opsi={HASIL} onChange={(v) => setData('hasil', v)} disabled={!bisaEdit} />
                    </Field>
                </Seksi>

                {bisaEdit && (
                    <div className={`${card} sticky bottom-3 z-30 flex justify-end p-3.5 shadow-xl shadow-slate-900/10`}>
                        <button
                            type="submit"
                            disabled={form.processing}
                            className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-xs font-semibold text-white shadow-md shadow-blue-500/30 transition hover:-translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Save className="h-4 w-4" />
                            {form.processing ? 'Menyimpan...' : 'Simpan analisa'}
                        </button>
                    </div>
                )}
            </form>

            <KonfirmasiModal
                open={konfirmasi}
                judul={ada ? 'Simpan perubahan analisa?' : 'Simpan analisa?'}
                pesan={`Analisa untuk ${rrf.rrf_no ?? 'RRF ini'} akan disimpan. Pastikan isinya sudah benar.`}
                loading={form.processing}
                onYa={kirim}
                onBatal={() => setKonfirmasi(false)}
            />
        </ProduksiLayout>
    );
}