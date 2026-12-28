import React, { useEffect, useState } from 'react';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, FileSpreadsheet, Image as ImageIcon, Plus, Save, Search, Trash2 } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';
import BagianReport from '../../../Components/MtcBagianReport';

const urlKembali = () => sessionStorage.getItem('laporanKembali') || '/mtc/laporan?tab=list';

const card =
    'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const inputCls =
    'w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 py-2.5 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10 disabled:cursor-not-allowed disabled:bg-slate-100 disabled:text-slate-500';

const JENIS = [['baru', 'Baru'], ['berulang', 'Berulang']];
const FAKTOR = [['internal', 'Internal'], ['eksternal', 'Eksternal']];
const M4 = [['man', 'Man'], ['machine', 'Machine'], ['material', 'Material'], ['method', 'Method'], ['environment', 'Environment']];
const HASIL = [['efektif', 'Efektif'], ['belum_efektif', 'Belum efektif']];
const CEK_KOSONG = { kategori: '', potensi: '', std: '', act: '', hasil: '' };

const CM = [
    ['cm_what', 'What (apa yang dilakukan)'],
    ['cm_why', 'Why (kenapa dilakukan)'],
    ['cm_where', 'Where (di mana)'],
    ['cm_when', 'When (kapan)'],
    ['cm_who', 'Who (siapa)'],
    ['cm_how', 'How (bagaimana)'],
];

/** Modal konfirmasi "Apakah Anda yakin?" (mode `bahaya` = merah, untuk hapus) */
function KonfirmasiModal({
    open,
    judul,
    pesan,
    teksYa = 'Ya, simpan',
    teksLoading = 'Menyimpan...',
    bahaya = false,
    loading,
    onYa,
    onBatal,
}) {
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
                    <div
                        className={`mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-gradient-to-br text-white shadow-lg ${
                            bahaya ? 'from-rose-500 to-red-600 shadow-rose-300/50' : 'from-blue-500 to-indigo-600 shadow-blue-300/50'
                        }`}
                    >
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
                        className={`inline-flex cursor-pointer items-center justify-center gap-2 rounded-xl bg-gradient-to-r px-4 py-2.5 text-sm font-semibold text-white shadow-md transition hover:-translate-y-0.5 active:scale-[0.97] disabled:cursor-not-allowed disabled:opacity-70 disabled:hover:translate-y-0 ${
                            bahaya ? 'from-rose-600 to-red-600 shadow-rose-500/30' : 'from-blue-600 to-indigo-600 shadow-blue-500/30'
                        }`}
                    >
                        {loading && <span className="h-4 w-4 animate-spin rounded-full border-2 border-white/40 border-t-white" />}
                        {loading ? teksLoading : teksYa}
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

/** Kotak ringkas untuk strip header (Line, PIC, Bulan, Minggu) */
const Ringkas = ({ label, value }) => (
    <div className="px-4 py-3">
        <p className="text-[11px] font-semibold uppercase tracking-wide text-slate-400">{label}</p>
        <p className="mt-0.5 truncate text-sm font-bold text-slate-800">{value || '-'}</p>
    </div>
);

/** Satu kolom foto (Before / After), gaya header berwarna seperti di Excel */
function FotoKolom({ judul, warna, foto }) {
    return (
        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
            <div className={`px-3 py-2 text-center text-xs font-bold text-white ${warna}`}>{judul}</div>

            <div className="p-3">
                {foto.length === 0 ? (
                    <div className="flex h-44 flex-col items-center justify-center gap-2 rounded-lg border border-dashed border-slate-200 bg-slate-50 px-3 text-center text-slate-400">
                        <ImageIcon className="h-6 w-6" />
                        <p className="text-xs">Belum ada foto {judul.toLowerCase()}. Foto diunggah Admin di halaman RRF.</p>
                    </div>
                ) : (
                    <div className={`grid gap-2 ${foto.length > 1 ? 'grid-cols-2' : 'grid-cols-1'}`}>
                        {foto.map((f, i) => (
                            <a
                                key={i}
                                href={f.url}
                                target="_blank"
                                rel="noreferrer"
                                className="block overflow-hidden rounded-lg border border-slate-200 bg-slate-50"
                            >
                                <img src={f.url} alt={`Foto ${judul} ${i + 1}`} className="h-44 w-full object-contain" />
                            </a>
                        ))}
                    </div>
                )}
            </div>
        </div>
    );
}

export default function Analisa({ rrf, analisa, ada, pernah, bisaEdit }) {
    const [konfirmasi, setKonfirmasi] = useState(false);
    const [hapusModal, setHapusModal] = useState(false);
    const [menghapus, setMenghapus] = useState(false);

    const form = useForm({
        ...Object.fromEntries(Object.entries(analisa).map(([k, v]) => [k, v ?? ''])),
        // Belum pernah diisi: sarankan Baru/Berulang dari riwayat mesin
        jenis_problem: analisa.jenis_problem ?? (ada ? '' : pernah > 0 ? 'berulang' : 'baru'),
        cek_4m: Array.isArray(analisa.cek_4m) ? analisa.cek_4m : [],
    });

    const { data, setData, errors } = form;
    const set = (k) => (e) => setData(k, e.target.value);
    const fotoBefore = rrf.photos.filter((f) => f.tipe === 'before');
    const fotoAfter = rrf.photos.filter((f) => f.tipe === 'after');

    const ubahCek = (i, k, v) => setData('cek_4m', data.cek_4m.map((r, idx) => (idx === i ? { ...r, [k]: v } : r)));
    const tambahCek = () => setData('cek_4m', [...data.cek_4m, { ...CEK_KOSONG }]);
    const hapusCek = (i) => setData('cek_4m', data.cek_4m.filter((_, idx) => idx !== i));

    // Submit form -> tampilkan modal konfirmasi dulu
    const simpan = (e) => {
        e.preventDefault();
        if (bisaEdit && !form.processing) setKonfirmasi(true);
    };

    // Klik "Ya, simpan" -> baru kirim ke server
    const kirim = () => {
        form.transform((d) => ({ ...d, _method: 'put' }));
        form.post(`/mtc/laporan/analisa/${rrf.id}`, {
            forceFormData: true,
            preserveScroll: true,
            onFinish: () => setKonfirmasi(false),
        });
    };

    // Klik "Ya, hapus" -> hapus di server, lalu kosongkan form.
    // Inertia memakai ulang komponen yang sama setelah redirect, jadi state
    // form tidak otomatis reset; kosongkan manual setelah berhasil.
    const hapus = () => {
        router.delete(`/mtc/laporan/analisa/${rrf.id}`, {
            preserveScroll: true,
            onStart: () => setMenghapus(true),
            onSuccess: () => {
                form.clearErrors();
                form.setData({
                    ...Object.fromEntries(Object.keys(analisa).map((k) => [k, ''])),
                    jenis_problem: pernah > 0 ? 'berulang' : 'baru',
                    cek_4m: [],
                });
            },
            onFinish: () => {
                setMenghapus(false);
                setHapusModal(false);
            },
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

                    <div className="flex flex-wrap items-center gap-2">
                        {ada && (
                            <>
                                <a
                                    href={`/mtc/laporan/analisa/${rrf.id}/export`}
                                    className="inline-flex h-10 items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-100"
                                >
                                    <FileSpreadsheet className="h-4 w-4" /> Export Report Penanganan
                                </a>
                            </>
                        )}
                        <Link
                            href={urlKembali()}
                            className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 transition hover:border-blue-200 hover:bg-blue-50 hover:text-blue-700"
                        >
                            <ArrowLeft className="h-4 w-4" /> Laporan
                        </Link>
                    </div>
                </section>
                
                {/* RINGKASAN GAYA EXCEL */}
                <section className={`${card} overflow-hidden`}>
                    <div className="grid grid-cols-2 divide-x divide-y divide-slate-100 sm:grid-cols-4 sm:divide-y-0">
                        <Ringkas label="Line" value={rrf.lokasi} />
                        <Ringkas label="PIC" value={rrf.pic} />
                        <Ringkas label="Bulan" value={rrf.bulan} />
                        <Ringkas label="Minggu" value={rrf.minggu} />
                    </div>
                    <div className="border-t border-amber-200 bg-amber-50 px-4 py-3">
                        <p className="text-[11px] font-semibold uppercase tracking-wide text-amber-700">Problem</p>
                        <p className="mt-0.5 text-base font-bold text-slate-900">{rrf.problem || '-'}</p>
                    </div>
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

                {/* CEK 4M */}
                <Seksi judul="Analisa 4M (Standard vs Actual)" deskripsi="Periksa tiap faktor: apa standarnya, apa kondisi aktual, dan hasil cek di lapangan (O = sesuai, X = tidak sesuai).">
                    {data.cek_4m.length === 0 && <p className="text-xs text-slate-400">Belum ada baris. Klik "Tambah baris".</p>}

                    {data.cek_4m.map((r, i) => (
                        <div key={i} className="grid gap-2 rounded-xl border border-slate-100 bg-slate-50/60 p-3 sm:grid-cols-[130px_1fr_1fr_1fr_90px_auto] sm:items-center">
                            <select value={r.kategori ?? ''} onChange={(e) => ubahCek(i, 'kategori', e.target.value)} disabled={!bisaEdit} className={inputCls}>
                                <option value="">4M...</option>
                                {M4.map(([k, l]) => (
                                    <option key={k} value={k}>{l}</option>
                                ))}
                            </select>
                            <input placeholder="Potensi problem" value={r.potensi ?? ''} onChange={(e) => ubahCek(i, 'potensi', e.target.value)} disabled={!bisaEdit} className={inputCls} />
                            <input placeholder="Std" value={r.std ?? ''} onChange={(e) => ubahCek(i, 'std', e.target.value)} disabled={!bisaEdit} className={inputCls} />
                            <input placeholder="Act" value={r.act ?? ''} onChange={(e) => ubahCek(i, 'act', e.target.value)} disabled={!bisaEdit} className={inputCls} />
                            <select value={r.hasil ?? ''} onChange={(e) => ubahCek(i, 'hasil', e.target.value)} disabled={!bisaEdit} className={inputCls}>
                                <option value="">Hasil</option>
                                <option value="O">O</option>
                                <option value="X">X</option>
                            </select>
                            {bisaEdit && (
                                <button
                                    type="button"
                                    onClick={() => hapusCek(i)}
                                    aria-label="Hapus baris"
                                    className="flex h-10 w-10 cursor-pointer items-center justify-center rounded-xl text-slate-300 transition hover:bg-rose-50 hover:text-rose-600"
                                >
                                    <Trash2 className="h-4 w-4" />
                                </button>
                            )}
                        </div>
                    ))}

                    {errors.cek_4m && <p className="text-xs font-medium text-rose-600">{errors.cek_4m}</p>}

                    {bisaEdit && data.cek_4m.length < 20 && (
                        <button
                            type="button"
                            onClick={tambahCek}
                            className="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-dashed border-slate-300 px-3.5 py-2 text-xs font-semibold text-slate-600 transition hover:border-blue-400 hover:bg-blue-50 hover:text-blue-700"
                        >
                            <Plus className="h-3.5 w-3.5" /> Tambah baris
                        </button>
                    )}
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

                <BagianReport form={form} disabled={!bisaEdit} />
                {/* TINDAK LANJUT */}
                <Seksi judul="Tindak lanjut">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="PIC tindak lanjut" error={errors.pic_followup}>
                            <input value={data.pic_followup} onChange={set('pic_followup')} disabled={!bisaEdit} className={inputCls} />
                        </Field>
                        <Field label="Target selesai" error={errors.target_selesai}>
                            <input type="date" value={data.target_selesai} onChange={set('target_selesai')} disabled={!bisaEdit} className={inputCls} />
                        </Field>
                    </div>
                </Seksi>

                {/* PENANGANAN: Before | After | Evaluasi */}
                <Seksi judul="Penanganan" deskripsi="Foto diambil dari RRF yang diisi Admin Maintenance. Evaluasi diisi di sini.">
                    <div className="grid gap-4 lg:grid-cols-3">
                        <FotoKolom judul="Before" warna="bg-orange-500" foto={fotoBefore} />
                        <FotoKolom judul="After" warna="bg-emerald-500" foto={fotoAfter} />

                        <div className="overflow-hidden rounded-xl border border-slate-200 bg-white">
                            <div className="bg-sky-500 px-3 py-2 text-center text-xs font-bold text-white">Evaluasi</div>
                            <div className="space-y-4 p-3">
                                <Field label="Evaluasi hasil" error={errors.evaluasi}>
                                    <textarea rows={5} value={data.evaluasi} onChange={set('evaluasi')} disabled={!bisaEdit} className={inputCls} />
                                </Field>
                                <Field label="Hasil" error={errors.hasil}>
                                    <Pilihan nilai={data.hasil} opsi={HASIL} onChange={(v) => setData('hasil', v)} disabled={!bisaEdit} />
                                </Field>
                            </div>
                        </div>
                    </div>
                </Seksi>
                {bisaEdit && (
                    <div className={`${card} sticky bottom-3 z-30 flex items-center justify-between gap-3 p-3.5 shadow-xl shadow-slate-900/10`}>
                        {ada ? (
                            <button
                                type="button"
                                onClick={() => setHapusModal(true)}
                                disabled={form.processing || menghapus}
                                className="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-semibold text-rose-700 transition hover:bg-rose-100 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <Trash2 className="h-4 w-4" /> Hapus analisa
                            </button>
                        ) : (
                            <span />
                        )}

                        <button
                            type="submit"
                            disabled={form.processing || menghapus}
                            className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-xs font-semibold text-white shadow-md shadow-blue-500/30 transition hover:-translate-y-0.5 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Save className="h-4 w-4" />
                            {form.processing ? 'Menyimpan...' : 'Simpan analisa'}
                        </button>
                    </div>
                )}
            </form>

            {/* Konfirmasi simpan */}
            <KonfirmasiModal
                open={konfirmasi}
                judul={ada ? 'Simpan perubahan analisa?' : 'Simpan analisa?'}
                pesan={`Analisa untuk ${rrf.rrf_no ?? 'RRF ini'} akan disimpan. Pastikan isinya sudah benar.`}
                loading={form.processing}
                onYa={kirim}
                onBatal={() => setKonfirmasi(false)}
            />

            {/* Konfirmasi hapus */}
            <KonfirmasiModal
                open={hapusModal}
                bahaya
                judul="Hapus analisa?"
                pesan={`Seluruh isi analisa untuk ${rrf.rrf_no ?? 'RRF ini'} akan dihapus dan form kembali kosong. Tindakan ini tidak bisa dibatalkan.`}
                teksYa="Ya, hapus"
                teksLoading="Menghapus..."
                loading={menghapus}
                onYa={hapus}
                onBatal={() => setHapusModal(false)}
            />
        </ProduksiLayout>
    );
}