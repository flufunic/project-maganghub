import React, { useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AlertTriangle, ArrowLeft, ClipboardList, Plus, Printer, Save, Settings, Trash2, X } from 'lucide-react';

import ProduksiLayout from '../../../Components/ProduksiLayout';
import { Grafik, angka, desimal } from '../../../Components/GrafikMtc';

const BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_12px_40px_-12px_rgba(15,23,42,0.12)]';
const inputCls = 'w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-400 focus:bg-white focus:ring-4 focus:ring-blue-500/10 disabled:cursor-not-allowed disabled:opacity-60';
const selectCls = `h-10 ${inputCls} !w-auto font-semibold`;
const btnBiru = 'inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-xl bg-blue-600 px-4 text-xs font-semibold text-white transition hover:bg-blue-700 disabled:opacity-50';
const btnKecil = 'inline-flex cursor-pointer items-center gap-1 rounded-lg border border-slate-200 px-3 py-1.5 text-[11px] font-semibold text-slate-600 hover:bg-slate-50';

const persen = (n) => (n === null || n === undefined ? '-' : `${desimal(n)}%`);
const rupiah = (n) => `Rp ${angka(n)}`;

const Th = ({ children, className = '' }) => (
    <th className={`whitespace-nowrap border-b border-white/10 bg-[#0b1a4d] px-3 py-3 text-left text-xs font-semibold text-white/90 ${className}`}>{children}</th>
);
const Td = ({ children, className = '' }) => (
    <td className={`border-b border-slate-100 px-3 py-2.5 text-xs text-slate-600 ${className}`}>{children}</td>
);
const Field = ({ label, children }) => (
    <label className="block">
        <span className="mb-1 block text-[11px] font-semibold text-slate-500">{label}</span>
        {children}
    </label>
);

/* ---------- TAB RESUME: satu tabel berisi semua angka ---------- */

function TabelResume({ kolom, grup }) {
    return (
        <div className="overflow-x-auto rounded-2xl border border-slate-100">
            <table className="w-full min-w-[560px] border-separate border-spacing-0">
                <thead>
                    <tr>
                        <Th>Indikator</Th>
                        {kolom.map((k) => <Th key={k.label} className="text-center">{k.label}</Th>)}
                    </tr>
                </thead>
                <tbody>
                    {grup.map((g) => (
                        <React.Fragment key={g.judul}>
                            <tr>
                                <td colSpan={kolom.length + 1} className="bg-slate-100 px-3 py-1.5 text-[11px] font-bold uppercase tracking-wide text-slate-500">{g.judul}</td>
                            </tr>
                            {g.baris.map((b) => (
                                <tr key={b.label} className="hover:bg-blue-50/40">
                                    <Td className="font-semibold text-slate-700">{b.label}</Td>
                                    {kolom.map((k) => {
                                        const v = b.nilai(k.d);
                                        const ada = b.target != null && v != null;
                                        const buruk = ada && (b.baik === 'max' ? v < b.target : v > b.target);

                                        return (
                                            <Td key={k.label} className={`text-center ${ada ? (buruk ? 'bg-rose-50 font-bold text-rose-600' : 'bg-emerald-50 font-bold text-emerald-700') : ''}`}>
                                                {b.fmt ? b.fmt(v) : angka(v)}
                                            </Td>
                                        );
                                    })}
                                </tr>
                            ))}
                        </React.Fragment>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

function Resume({ laporan, kategori }) {
    const { minggu, bulan, setting } = laporan;

    if (!minggu.length) return <p className="px-4 py-12 text-center text-sm text-slate-400">Belum ada data.</p>;

    const kolom = [...minggu.map((w) => ({ label: `W${w.minggu}`, d: w })), { label: 'Bulan', d: bulan }];
    const labels = minggu.map((w) => `W${w.minggu}`);
    const tetap = (v) => minggu.map(() => v);

    return (
        <div className="space-y-5 p-4 sm:p-5">
            <div className="grid gap-4 lg:grid-cols-3">
                {[
                    ['Efektifitas mesin (%)', minggu.map((w) => w.eff_mesin), setting.target_eff_mesin, '#2563eb'],
                    ['Efektifitas waktu (%)', minggu.map((w) => w.eff_waktu), setting.target_eff_waktu, '#10b981'],
                    ['MTTR (menit)', minggu.map((w) => w.mttr), setting.target_mttr, '#8b5cf6'],
                ].map(([judul, nilai, target, warna]) => (
                    <div key={judul} className="rounded-2xl border border-slate-100 p-3">
                        <h3 className="text-sm font-bold text-slate-900">{judul}</h3>
                        <Grafik labels={labels} seri={[{ nama: 'Aktual', warna, nilai: nilai.map((v) => v ?? 0) }]} garis={[{ nama: `Target ${desimal(target)}`, warna: '#f59e0b', nilai: tetap(Number(target)) }]} fmt={desimal} />
                    </div>
                ))}
            </div>

            <TabelResume
                kolom={kolom}
                grup={[
                    {
                        judul: 'Efektifitas mesin',
                        baris: [
                            { label: 'Total mesin (mesin x hari kerja)', nilai: (d) => d.mesin_total },
                            { label: 'Mesin yang problem', nilai: (d) => d.mesin_problem },
                            { label: 'Eff mesin', nilai: (d) => d.eff_mesin, fmt: persen, target: setting.target_eff_mesin, baik: 'max' },
                        ],
                    },
                    {
                        judul: 'Efektifitas waktu operasional',
                        baris: [
                            { label: 'Total downtime (menit)', nilai: (d) => d.downtime },
                            { label: 'Eff waktu', nilai: (d) => d.eff_waktu, fmt: persen, target: setting.target_eff_waktu, baik: 'max' },
                            ...laporan.lantai.zona_list.map((z) => ({ label: `Downtime ${z.divisi} (menit)`, nilai: (d) => d.zona_menit?.[z.kode] ?? 0 })),
                        ],
                    },
                    {
                        judul: 'MTTR & MTBF',
                        baris: [
                            { label: 'Frekuensi problem', nilai: (d) => d.frekuensi },
                            { label: 'MTTR (menit / kejadian)', nilai: (d) => d.mttr, fmt: desimal, target: setting.target_mttr, baik: 'min' },
                            { label: 'MTBF (jam)', nilai: (d) => (d.mtbf === null ? null : d.mtbf / 60), fmt: desimal },
                        ],
                    },
                    {
                        judul: 'Spesifikasi problem',
                        baris: [
                            { label: 'Part rusak (total)', nilai: (d) => d.part_rusak },
                            ...kategori.map((k) => ({ label: k.label, nilai: (d) => d.spesifikasi[k.kode] })),
                        ],
                    },
                    {
                        judul: 'Cost',
                        baris: [
                            { label: 'Spare part', nilai: (d) => d.cost_spare, fmt: rupiah },
                            { label: 'Overtime', nilai: (d) => d.cost_overtime ?? 0, fmt: rupiah },
                            { label: 'Akumulasi', nilai: (d) => d.cost_acc, fmt: rupiah },
                        ],
                    },
                ]}
            />

            {laporan.pareto.length > 0 && (
                <div className="overflow-x-auto rounded-2xl border border-slate-100">
                    <table className="w-full min-w-[480px] border-separate border-spacing-0">
                        <thead>
                            <tr><Th>Pareto problem (menit)</Th><Th className="text-right">Menit</Th><Th className="text-right">Kali</Th><Th className="text-right">Kumulatif</Th></tr>
                        </thead>
                        <tbody>
                            {laporan.pareto.map((p) => (
                                <tr key={p.problem}>
                                    <Td className="font-semibold text-slate-700">{p.problem}</Td>
                                    <Td className="text-right font-bold text-slate-800">{angka(p.menit)}</Td>
                                    <Td className="text-right">{angka(p.frekuensi)}</Td>
                                    <Td className="text-right">{persen(p.kumulatif)}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}

            <p className="text-[11px] leading-5 text-slate-400">
                W1 = tgl 1-7, W2 = 8-14, W3 = 15-21, W4 = 22-28, W5 = 29 dst. Sel merah = melenceng dari target. MTBF = (mesin x hari kerja x waktu normal - downtime) / frekuensi.
            </p>
        </div>
    );
}

/* ---------- TAB CATATAN: semua isian manual, satu tombol simpan ---------- */

const KOSONG_PLAN = () => ({ background: '', activity: '', target: '', pic: '', keterangan: '', w: [false, false, false, false, false] });

function Catatan({ laporan, kategori, bisaEdit, peran }) {
    const c = laporan.catatanBulan ?? {};
    const { periode } = laporan;

    const [mg, setMg] = useState(() =>
        Object.fromEntries(
            laporan.minggu.map((w) => [w.minggu, {
                komentar_mesin: w.catatan?.komentar_mesin ?? '',
                kendala_mttr: w.catatan?.kendala_mttr ?? '',
                penanganan: w.catatan?.penanganan ?? '',
                ot: w.cost_overtime ?? 0,
            }]),
        ),
    );
    const [hasil, setHasil] = useState(c.hasil_pengamatan?.length ? c.hasil_pengamatan : ['']);
    const [plan, setPlan] = useState(c.activity_plan?.length ? c.activity_plan : [KOSONG_PLAN()]);
    const [advice, setAdvice] = useState(c.advice ?? '');
    const [follow, setFollow] = useState(c.follow_up ?? '');
    const [lagi, setLagi] = useState(false);

    const ubahMg = (w, k, v) => setMg((p) => ({ ...p, [w]: { ...p[w], [k]: v } }));
    const ubahPlan = (i, patch) => setPlan((p) => p.map((r, n) => (n === i ? { ...r, ...patch } : r)));

    const kirim = (payload) =>
        new Promise((selesai) =>
            router.post('/mtc/laporan/weekly/catatan', { tahun: periode.tahun, bulan: periode.bulan, lantai: periode.lantai, ...payload }, { preserveScroll: true, preserveState: true, onFinish: selesai }),
        );

    const simpanSemua = async () => {
        setLagi(true);

        if (bisaEdit) {
            for (const w of laporan.minggu) {
                const m = mg[w.minggu];

                await kirim({ minggu: w.minggu, cost_overtime: Number(m.ot) || 0, data: { komentar_mesin: m.komentar_mesin, kendala_mttr: m.kendala_mttr, penanganan: m.penanganan } });
            }

            await kirim({
                minggu: 0,
                data: {
                    hasil_pengamatan: hasil.filter((x) => x.trim() !== ''),
                    activity_plan: plan.filter((r) => ['background', 'activity', 'target', 'pic', 'keterangan'].some((k) => (r[k] ?? '').trim() !== '')),
                    advice,
                    follow_up: follow,
                },
            });
        } else {
            await kirim({ minggu: 0, data: { advice } });   // pimpinan: hanya advice
        }

        setLagi(false);
    };

    return (
        <div className="space-y-5 p-4 sm:p-5">
            {/* per minggu */}
            <div className="grid gap-4 xl:grid-cols-2">
                {laporan.minggu.map((w) => {
                    const t = w.terlama;
                    const m = w.mesin_banyak;

                    return (
                        <article key={w.minggu} className="rounded-2xl border border-slate-100 p-4">
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <h3 className="text-sm font-bold text-slate-900">Week {w.minggu} <span className="font-medium text-slate-400">(tgl {w.dari}-{w.sampai})</span></h3>
                                <span className="text-[11px] font-semibold text-slate-500">{angka(w.downtime)} menit · {w.frekuensi}x · MTTR {desimal(w.mttr)}</span>
                            </div>

                            <div className="mt-2 space-y-0.5 rounded-xl bg-slate-50 p-2.5 text-[11px] leading-5 text-slate-600">
                                <p><b>Mesin banyak problem:</b> {m ? `${m.nama} (${m.kali}x, ${angka(m.menit)} mnt)` : '-'}</p>
                                <p>
                                    <b>Penanganan terlama:</b>{' '}
                                    {t ? <>{t.problem}, {t.line}, {angka(t.menit)} mnt · <Link href={`/mtc/rrf/${t.rrf_id}`} className="font-semibold text-blue-600 hover:underline">{t.rrf_no}</Link></> : '-'}
                                </p>
                                {t?.root_cause && <p><b>Root cause:</b> {t.root_cause}</p>}
                                {t?.counter_measure && <p className="whitespace-pre-line"><b>Counter measure:</b> {t.counter_measure}</p>}
                                <p><b>Sparepart terbanyak:</b> {w.sparepart_top.length ? w.sparepart_top.map((p) => `${p.part_name} (${angka(p.qty)})`).join(', ') : '-'}</p>
                            </div>

                            <div className="mt-3 space-y-2.5">
                                <Field label="Komentar efektifitas">
                                    <textarea className={inputCls} rows={2} value={mg[w.minggu].komentar_mesin} disabled={!bisaEdit} onChange={(e) => ubahMg(w.minggu, 'komentar_mesin', e.target.value)} />
                                </Field>
                                <Field label="Kendala yang dialami">
                                    <textarea className={inputCls} rows={2} value={mg[w.minggu].kendala_mttr} disabled={!bisaEdit} onChange={(e) => ubahMg(w.minggu, 'kendala_mttr', e.target.value)} />
                                </Field>
                                <Field label="Penanganan">
                                    <textarea className={inputCls} rows={2} value={mg[w.minggu].penanganan} disabled={!bisaEdit} onChange={(e) => ubahMg(w.minggu, 'penanganan', e.target.value)} />
                                </Field>
                                <Field label="Cost overtime (Rp)">
                                    <input type="number" min="0" className={inputCls} value={mg[w.minggu].ot} disabled={!bisaEdit} onChange={(e) => ubahMg(w.minggu, 'ot', e.target.value)} />
                                </Field>
                            </div>
                        </article>
                    );
                })}
            </div>

            {/* hasil pengamatan */}
            <section className="rounded-2xl border border-slate-100 p-4">
                <h3 className="text-sm font-bold text-slate-900">Hasil pengamatan bulan ini</h3>
                <div className="mt-3 space-y-2">
                    {hasil.map((h, i) => (
                        <div key={i} className="flex items-center gap-2">
                            <span className="w-5 text-xs font-bold text-slate-400">{i + 1}</span>
                            <input className={inputCls} value={h} disabled={!bisaEdit} onChange={(e) => setHasil((p) => p.map((x, n) => (n === i ? e.target.value : x)))} />
                            {bisaEdit && hasil.length > 1 && (
                                <button type="button" className="cursor-pointer text-slate-300 hover:text-rose-500" onClick={() => setHasil((p) => p.filter((_, n) => n !== i))} aria-label="Hapus"><Trash2 className="h-4 w-4" /></button>
                            )}
                        </div>
                    ))}
                </div>
                {bisaEdit && hasil.length < 10 && <button type="button" className={`${btnKecil} mt-3`} onClick={() => setHasil((p) => [...p, ''])}><Plus className="h-3 w-3" /> Tambah</button>}
            </section>

            {/* activity plan */}
            <section className="rounded-2xl border border-slate-100 p-4">
                <h3 className="text-sm font-bold text-slate-900">Activity plan bulan selanjutnya</h3>
                <div className="mt-3 overflow-x-auto rounded-xl border border-slate-100">
                    <table className="w-full min-w-[920px] border-separate border-spacing-0">
                        <thead>
                            <tr>
                                <Th>Background</Th><Th>Activity</Th><Th>Target</Th><Th>PIC</Th>
                                {['W1', 'W2', 'W3', 'W4', 'W5'].map((x) => <Th key={x} className="text-center">{x}</Th>)}
                                <Th>Keterangan</Th><Th />
                            </tr>
                        </thead>
                        <tbody>
                            {plan.map((r, i) => (
                                <tr key={i} className="align-top">
                                    {['background', 'activity', 'target', 'pic'].map((k) => (
                                        <Td key={k} className="min-w-[140px]"><input className={inputCls} value={r[k] ?? ''} disabled={!bisaEdit} onChange={(e) => ubahPlan(i, { [k]: e.target.value })} /></Td>
                                    ))}
                                    {r.w.map((v, k) => (
                                        <Td key={k} className="text-center"><input type="checkbox" checked={!!v} disabled={!bisaEdit} onChange={() => ubahPlan(i, { w: r.w.map((x, n) => (n === k ? !x : x)) })} className="h-4 w-4 cursor-pointer accent-blue-600" /></Td>
                                    ))}
                                    <Td className="min-w-[140px]"><input className={inputCls} value={r.keterangan ?? ''} disabled={!bisaEdit} onChange={(e) => ubahPlan(i, { keterangan: e.target.value })} /></Td>
                                    <Td>{bisaEdit && plan.length > 1 && <button type="button" className="cursor-pointer text-slate-300 hover:text-rose-500" onClick={() => setPlan((p) => p.filter((_, n) => n !== i))} aria-label="Hapus baris"><Trash2 className="h-4 w-4" /></button>}</Td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                {bisaEdit && plan.length < 15 && <button type="button" className={`${btnKecil} mt-3`} onClick={() => setPlan((p) => [...p, KOSONG_PLAN()])}><Plus className="h-3 w-3" /> Tambah baris</button>}
            </section>

            {/* advice & follow up */}
            <div className="grid gap-4 lg:grid-cols-2">
                <section className="rounded-2xl border border-slate-100 p-4">
                    <h3 className="text-sm font-bold text-slate-900">Advice pimpinan</h3>
                    <textarea className={`${inputCls} mt-3`} rows={4} value={advice} onChange={(e) => setAdvice(e.target.value)} />
                    {peran === 'pimpinan' && <p className="mt-1.5 text-[11px] text-slate-400">Pimpinan hanya mengisi kolom ini.</p>}
                </section>
                <section className="rounded-2xl border border-slate-100 p-4">
                    <h3 className="text-sm font-bold text-slate-900">Hasil follow up bulan lalu</h3>
                    <textarea className={`${inputCls} mt-3`} rows={4} value={follow} disabled={!bisaEdit} onChange={(e) => setFollow(e.target.value)} />
                </section>
            </div>

            {/* penyebab kerusakan: opsional, belum dipilih = "Tidak jelas" */}
            <details className="rounded-2xl border border-slate-100 p-4">
                <summary className="cursor-pointer text-sm font-bold text-slate-900">
                    Penyebab kerusakan per RRF <span className="font-medium text-slate-400">(opsional, belum dipilih = &quot;Tidak jelas&quot;)</span>
                </summary>
                <div className="mt-3 overflow-x-auto rounded-xl border border-slate-100">
                    <table className="w-full min-w-[760px] border-separate border-spacing-0">
                        <thead><tr><Th>Week</Th><Th>No. RRF</Th><Th>Line</Th><Th>Problem</Th><Th className="text-right">Menit</Th><Th>Penyebab</Th></tr></thead>
                        <tbody>
                            {laporan.rrf.map((r) => (
                                <tr key={r.rrf_id}>
                                    <Td>W{r.minggu}</Td>
                                    <Td><Link href={`/mtc/rrf/${r.rrf_id}`} className="font-semibold text-blue-600 hover:underline">{r.rrf_no}</Link></Td>
                                    <Td>{r.line || '-'}</Td>
                                    <Td>{r.problem}</Td>
                                    <Td className="text-right font-bold text-slate-800">{angka(r.menit)}</Td>
                                    <Td>
                                        <select className={`${selectCls} !h-8 min-w-[200px]`} value={r.kategori ?? ''} disabled={!bisaEdit} onChange={(e) => router.post(`/mtc/laporan/weekly/klasifikasi/${r.rrf_id}`, { kategori: e.target.value }, { preserveScroll: true, preserveState: true })}>
                                            <option value="">- Tidak jelas -</option>
                                            {kategori.filter((k) => k.kode !== 'tidak_jelas').map((k) => <option key={k.kode} value={k.kode}>{k.label}</option>)}
                                        </select>
                                    </Td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>

            <div className="sticky bottom-3 z-20 flex justify-end">
                <button type="button" onClick={simpanSemua} disabled={lagi} className={`${btnBiru} h-11 px-6 shadow-lg shadow-blue-500/30`}>
                    <Save className="h-4 w-4" /> {lagi ? 'Menyimpan...' : 'Simpan semua catatan'}
                </button>
            </div>
        </div>
    );
}

/* ---------- PENGATURAN (jendela kecil) ---------- */

function Pengaturan({ laporan, onTutup }) {
    const s = laporan.setting;
    const [f, setF] = useState({ plant: s.plant, jumlah_mesin: s.jumlah_mesin, waktu_normal: s.waktu_normal, target_eff_mesin: s.target_eff_mesin, target_eff_waktu: s.target_eff_waktu, target_mttr: s.target_mttr });
    const [libur, setLibur] = useState(laporan.hariKalender.filter((h) => h.libur).map((h) => h.tgl));
    const ubah = (k, v) => setF((p) => ({ ...p, [k]: v }));

    return (
        <div className="fixed inset-0 z-[200] flex items-center justify-center overflow-y-auto bg-slate-950/50 px-4 py-6 backdrop-blur-sm" onMouseDown={(e) => e.target === e.currentTarget && onTutup()}>
            <div className="w-full max-w-2xl rounded-3xl bg-white p-5 shadow-2xl">
                <div className="flex items-center justify-between">
                    <h2 className="text-base font-bold text-slate-900">Pengaturan {BULAN[laporan.periode.bulan - 1]} {laporan.periode.tahun} · {laporan.lantai.label}</h2>
                    <button type="button" onClick={onTutup} className="cursor-pointer text-slate-400 hover:text-slate-600" aria-label="Tutup"><X className="h-5 w-5" /></button>
                </div>

                <div className="mt-4 grid gap-3 md:grid-cols-3">
                    <Field label="Plant"><input className={inputCls} value={f.plant} onChange={(e) => ubah('plant', e.target.value)} /></Field>
                    <Field label="Jumlah mesin">
                        <input type="number" className={inputCls} value={f.jumlah_mesin} onChange={(e) => ubah('jumlah_mesin', e.target.value)} />
                        {s.mesin_zona != null && <span className="mt-1 block text-[11px] text-slate-400">Menu Zona &amp; Mesin: {angka(s.mesin_zona)}</span>}
                    </Field>
                    <Field label="Waktu normal / hari (menit)"><input type="number" className={inputCls} value={f.waktu_normal} onChange={(e) => ubah('waktu_normal', e.target.value)} /></Field>
                    <Field label="Target eff mesin (%)"><input type="number" step="0.01" className={inputCls} value={f.target_eff_mesin} onChange={(e) => ubah('target_eff_mesin', e.target.value)} /></Field>
                    <Field label="Target eff waktu (%)"><input type="number" step="0.01" className={inputCls} value={f.target_eff_waktu} onChange={(e) => ubah('target_eff_waktu', e.target.value)} /></Field>
                    <Field label="Target MTTR (menit)"><input type="number" step="0.01" className={inputCls} value={f.target_mttr} onChange={(e) => ubah('target_mttr', e.target.value)} /></Field>
                </div>

                <p className="mb-2 mt-4 text-xs font-semibold text-slate-600">Hari libur (merah = bukan hari kerja)</p>
                <div className="flex flex-wrap gap-1.5">
                    {laporan.hariKalender.map((h) => (
                        <button key={h.tgl} type="button" onClick={() => setLibur((p) => (p.includes(h.tgl) ? p.filter((x) => x !== h.tgl) : [...p, h.tgl]))} className={`w-12 cursor-pointer rounded-lg border py-1.5 text-center text-[11px] font-semibold ${libur.includes(h.tgl) ? 'border-rose-300 bg-rose-50 text-rose-600' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'}`}>
                            {h.tgl}<span className="block text-[9px] font-medium opacity-70">{h.hari}</span>
                        </button>
                    ))}
                </div>

                <div className="mt-5 flex justify-end">
                    <button type="button" className={btnBiru} onClick={() => router.post('/mtc/laporan/weekly/setting', { ...laporan.periode, ...f, hari_libur: libur }, { preserveScroll: true, preserveState: true, onSuccess: onTutup })}>
                        <Save className="h-3.5 w-3.5" /> Simpan pengaturan
                    </button>
                </div>
            </div>
        </div>
    );
}

/* ---------- HALAMAN ---------- */

export default function Weekly({ laporan, filters, bisaEdit, peran, kategori = [], lantaiOptions = [] }) {
    const [tab, setTab] = useState('resume');
    const [atur, setAtur] = useState(false);
    const { periode, bulan, setting } = laporan;
    const kunci = `${periode.tahun}-${periode.bulan}-${periode.lantai}`;

    const ubahFilter = (patch) => router.get('/mtc/laporan/weekly', { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <ProduksiLayout judul="Weekly Report Maintenance" tampilNotifikasi={false}>
            <Head title="Weekly Report Maintenance" />

            <div className="space-y-4 pb-2">
                <section className={`${card} flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-5`}>
                    <div className="flex items-center gap-3.5">
                        <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-500 to-indigo-600 text-white shadow-lg shadow-blue-500/30"><ClipboardList className="h-5 w-5" /></div>
                        <div>
                            <h1 className="text-lg font-bold tracking-tight text-slate-900">Weekly Report Maintenance</h1>
                            <p className="mt-0.5 text-xs text-slate-500">{setting.plant} · {setting.jumlah_mesin} mesin · {BULAN[periode.bulan - 1]} {periode.tahun} · {laporan.lantai.zona}</p>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 print:hidden">
                        <select className={selectCls} value={filters.lantai} onChange={(e) => ubahFilter({ lantai: e.target.value })} aria-label="Lantai">
                            {lantaiOptions.map((l) => <option key={l.kode} value={l.kode}>{l.label}</option>)}
                        </select>
                        <select className={selectCls} value={filters.bulan} onChange={(e) => ubahFilter({ bulan: e.target.value })} aria-label="Bulan">
                            {BULAN.map((b, i) => <option key={b} value={i + 1}>{b}</option>)}
                        </select>
                        <input type="number" className={`${selectCls} w-24`} value={filters.tahun} min="2020" max="2100" onChange={(e) => e.target.value.length === 4 && ubahFilter({ tahun: e.target.value })} aria-label="Tahun" />
                        {bisaEdit && (
                            <button type="button" onClick={() => setAtur(true)} title="Pengaturan" className="inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-600 hover:bg-slate-50"><Settings className="h-4 w-4" /></button>
                        )}
                        <button type="button" onClick={() => window.print()} className="inline-flex h-10 cursor-pointer items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-slate-50"><Printer className="h-4 w-4" /> Cetak</button>
                        <Link href="/mtc/laporan" className="inline-flex h-10 items-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-xs font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700"><ArrowLeft className="h-4 w-4" /> Laporan</Link>
                    </div>
                </section>

                {!setting.tersimpan && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800 print:hidden">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <p>Bulan ini belum punya pengaturan sendiri (memakai nilai bulan sebelumnya). Buka ikon gear lalu Simpan untuk mengunci.</p>
                    </div>
                )}

                {laporan.lantai.tanpa_zona > 0 && (
                    <div className="flex items-start gap-3 rounded-2xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
                        <AlertTriangle className="mt-0.5 h-4 w-4 shrink-0" />
                        <p>{laporan.lantai.tanpa_zona} RRF bulan ini belum terpetakan ke zona sehingga tidak masuk hitungan. Cek nama line di menu Zona &amp; Mesin.</p>
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3 xl:grid-cols-4">
                    {[
                        ['Efektifitas mesin', persen(bulan.eff_mesin), `Target ${persen(setting.target_eff_mesin)}`, bulan.eff_mesin !== null && bulan.eff_mesin < setting.target_eff_mesin],
                        ['Efektifitas waktu', persen(bulan.eff_waktu), `Target ${persen(setting.target_eff_waktu)}`, bulan.eff_waktu !== null && bulan.eff_waktu < setting.target_eff_waktu],
                        ['MTTR', `${desimal(bulan.mttr)} mnt`, `Target ${desimal(setting.target_mttr)} mnt`, bulan.mttr > setting.target_mttr],
                        ['MTBF', bulan.mtbf === null ? '-' : `${desimal(bulan.mtbf / 60)} jam`, `${angka(bulan.frekuensi)} kejadian`, false],
                    ].map(([judul, nilai, ket, buruk]) => (
                        <div key={judul} className={`${card} p-4`}>
                            <p className="text-xs font-medium text-slate-500">{judul}</p>
                            <p className={`mt-1.5 text-2xl font-bold tracking-tight ${buruk ? 'text-rose-600' : 'text-slate-900'}`}>{nilai}</p>
                            <p className="text-[11px] text-slate-400">{ket}</p>
                        </div>
                    ))}
                </div>

                <section className={`${card} overflow-hidden`}>
                    <div className="flex gap-1 border-b border-slate-100 px-3 pt-3 print:hidden">
                        {[['resume', 'Resume'], ['catatan', 'Catatan']].map(([k, l]) => (
                            <button key={k} type="button" onClick={() => setTab(k)} className={`cursor-pointer rounded-t-lg px-4 py-2.5 text-xs font-semibold transition ${tab === k ? 'border-b-2 border-blue-600 text-blue-700' : 'text-slate-500 hover:text-slate-800'}`}>{l}</button>
                        ))}
                    </div>

                    {tab === 'resume' && <Resume laporan={laporan} kategori={kategori} />}
                    {tab === 'catatan' && <Catatan key={kunci} laporan={laporan} kategori={kategori} bisaEdit={bisaEdit} peran={peran} />}
                </section>
            </div>

            {atur && <Pengaturan key={kunci} laporan={laporan} onTutup={() => setAtur(false)} />}
        </ProduksiLayout>
    );
}