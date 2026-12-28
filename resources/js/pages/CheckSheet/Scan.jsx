import React, { useState } from 'react';
import { Head, router, usePage } from '@inertiajs/react';
import Sidebar from '@/Components/Sidebar';
import HamburgerBadge from '@/Components/HamburgerBadge';
import ScanModal from './ScanModal';

const statusHariIni = (s) => {
    if (!s.item_harian) return 'lain';
    if (s.hari_ini >= s.item_harian) return 'sudah';
    return s.hari_ini > 0 ? 'sebagian' : 'belum';
};

const BADGE = {
    belum: ['Belum dicek', 'bg-red-50 text-red-600'],
    sebagian: ['Sebagian', 'bg-amber-50 text-amber-700'],
    sudah: ['Sudah dicek', 'bg-emerald-50 text-emerald-700'],
    lain: ['Tanpa item harian', 'bg-slate-100 text-slate-500'],
};

// bulan yang sudah lewat dinilai dari persen sebulan, bukan dari hari ini
const statusBulan = (s) => {
    if (s.persen === null) return 'lain';
    if (s.persen >= 100) return 'sudah';
    return s.persen > 0 ? 'sebagian' : 'belum';
};

const BADGE_BULAN = { belum: 'Belum diisi', sebagian: 'Belum lengkap', sudah: 'Lengkap', lain: 'Belum ada hitungan' };

// warna kotak bulan: makin tinggi persennya makin hijau
const warna = (p) => {
    if (p === null) return 'bg-slate-50 text-slate-400';
    if (p >= 80) return 'bg-emerald-100 text-emerald-800';
    if (p >= 40) return 'bg-amber-100 text-amber-800';
    return 'bg-red-50 text-red-700';
};

// penanda abnormality: merah = masih ada yang belum selesai, abu = sudah selesai semua
function Tanda({ data, pendek }) {
    if (!data) return null;
    const ket = `${data.total} abnormality, ${data.open} belum selesai`;
    return (
        <span title={ket} aria-label={ket}
            className={`block text-[10px] font-semibold ${data.open ? 'text-rose-600' : 'text-slate-500'}`}>
            {data.total} {pendek ? 'abn.' : 'abnormality'}
        </span>
    );
}

const NAMA_BULAN = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

const URUTAN = { belum: 0, sebagian: 1, sudah: 2, lain: 3 };

// data: [label, nilai, keterangan, warna]
const GAYA = {
    biru: 'border-blue-500 bg-blue-50/60 text-blue-700',
    hijau: 'border-emerald-500 bg-emerald-50/60 text-emerald-700',
    kuning: 'border-amber-500 bg-amber-50/60 text-amber-700',
    ungu: 'border-violet-500 bg-violet-50/60 text-violet-700',
    merah: 'border-rose-500 bg-rose-50/60 text-rose-700',
};

function Angka({ data }) {
    return (
        <div className={`grid grid-cols-2 gap-3 ${data.length === 3 ? 'lg:grid-cols-3' : 'lg:grid-cols-4'}`}>
            {data.map(([label, nilai, ket, gaya]) => (
                <div key={label} className={`rounded-xl border-t-4 p-3 shadow-sm ${GAYA[gaya]}`}>
                    <p className="text-xs font-semibold text-slate-600">{label}</p>
                    <p className="mt-1 text-3xl font-bold">{nilai}</p>
                    <p className="mt-1 text-[11px] text-slate-500">{ket}</p>
                </div>
            ))}
        </div>
    );
}

export default function Scan({ ringkasan = [], tahunan, bulan, tahun }) {
    const { errors } = usePage().props;
    const [showSidebar, setShowSidebar] = useState(false);
    const [scan, setScan] = useState(false);
    const [cari, setCari] = useState('');
    const [filter, setFilter] = useState('semua');

    const now = new Date();
    const bulanIni = bulan === now.getMonth() + 1 && tahun === now.getFullYear();
    const status = bulanIni ? statusHariIni : statusBulan;
    const wajib = ringkasan.filter((s) => status(s) !== 'lain');
    const hitung = (st) => ringkasan.filter((s) => status(s) === st).length;
    const daftarTahun = Array.from({ length: now.getFullYear() - 2024 }, (_, i) => 2025 + i);
    const ganti = (b, t) =>
        router.get('/check-sheets', { bulan: b, tahun: t }, { preserveState: true, preserveScroll: true });
    const persen = ringkasan.filter((s) => s.persen !== null);
    const rata = persen.length
        ? `${Math.floor(persen.reduce((a, s) => a + s.persen, 0) / persen.length)}%`
        : '-';
    const abnormal = ringkasan.reduce((a, s) => a + s.abnormal, 0);

    const tandaBulan = (i) => {
        const isi = Object.values(tahunan.tanda).map((t) => t[i]).filter(Boolean);
        if (!isi.length) return null;
        return isi.reduce((a, t) => ({ total: a.total + t.total, open: a.open + t.open }), { total: 0, open: 0 });
    };

    // indeks bulan dengan persen paling tinggi (-1 kalau belum ada data)
    const terbaik = tahunan.per_bulan.reduce(
        (best, p, i) => (p !== null && (best < 0 || p > tahunan.per_bulan[best]) ? i : best), -1);

    const list = ringkasan
        .filter((s) => filter === 'semua' || status(s) === filter)
        .filter((s) => `${s.nama} ${s.line} ${s.divisi}`.toLowerCase().includes(cari.toLowerCase()))
        .sort((a, b) => URUTAN[status(a)] - URUTAN[status(b)]);

    return (
        <>
            <Head title="Check Sheet Prediktif" />
            <Sidebar open={showSidebar} onClose={() => setShowSidebar(false)} />

            <div className="min-h-dvh bg-slate-50 pb-24 text-slate-800">
                <header className="sticky top-0 z-20 flex items-center gap-3 bg-gradient-to-r from-[#061033] to-[#12328a] px-4 py-2.5">
                    <button type="button" onClick={() => setShowSidebar(true)} aria-label="Buka menu"
                        className="relative h-8 w-8 rounded-lg bg-white/10 text-white">
                        ☰
                        <HamburgerBadge open={showSidebar} />
                    </button>
                    <div>
                        <h1 className="text-sm font-semibold text-white">Check Sheet Prediktif</h1>
                        <p className="text-[11px] text-blue-200">Resume {NAMA_BULAN[bulan - 1]} {tahun}</p>
                    </div>
                </header>

                <main className="w-full space-y-3 p-3 sm:px-5">
                    {errors?.kode && <p className="rounded-lg bg-red-50 p-3 text-xs text-red-600">{errors.kode}</p>}

                    <section className="space-y-3 rounded-xl bg-white p-3 shadow-sm">
                        <div className="flex items-center justify-between">
                            <h2 className="text-sm font-bold text-slate-900">Rekap setahun</h2>
                            <select value={tahun} onChange={(e) => ganti(bulan, Number(e.target.value))} aria-label="Tahun"
                                className="w-24 rounded-lg border border-slate-200 bg-white py-1 text-sm">
                                {daftarTahun.map((t) => <option key={t} value={t}>{t}</option>)}
                            </select>
                        </div>
                        <Angka data={[
                            ['Rata-rata setahun', tahunan.rata === null ? '-' : `${tahunan.rata}%`, 'Item harian', 'biru'],
                            ['Mesin pernah dicek', `${tahunan.mesin}/${ringkasan.length}`, `${ringkasan.length - tahunan.mesin} belum pernah`, 'hijau'],
                            ['Abnormality setahun', tahunan.abnormal_total, `${tahunan.abnormal} belum selesai`, 'merah'],
                        ]} />
                        <div className="grid grid-cols-6 gap-1 lg:grid-cols-12">
                            {tahunan.per_bulan.map((p, i) => (
                                <button key={NAMA_BULAN[i]} type="button" onClick={() => ganti(i + 1, tahun)}
                                    className={`rounded-md py-1 text-center ${bulan === i + 1 ? 'ring-2 ring-blue-600' : ''} ${warna(p)}`}>
                                    <span className="block text-[10px]">{NAMA_BULAN[i].slice(0, 3)}</span>
                                    <span className="block text-sm font-bold">{p === null ? '-' : `${p}%`}</span>
                                    <Tanda data={tandaBulan(i)} />
                                </button>
                            ))}
                        </div>
                    </section>

                    <section className="space-y-2 rounded-xl bg-white p-3 shadow-sm">
                        <h2 className="text-sm font-bold text-slate-900">{NAMA_BULAN[bulan - 1]} {tahun}</h2>
                        <Angka data={[
                            [bulanIni ? 'Sudah dicek hari ini' : 'Terisi lengkap', `${hitung('sudah')}/${wajib.length}`, bulanIni ? 'Semua item harian terisi' : '100% dalam sebulan', 'hijau'],
                            [bulanIni ? 'Belum dicek hari ini' : 'Belum diisi', hitung('belum'), `${hitung('sebagian')} baru sebagian`, 'kuning'],
                            ['Rata-rata sebulan', rata, 'Item harian', 'biru'],
                            ['Abnormality', abnormal, 'Belum selesai', 'merah'],
                        ]} />
                    </section>

                    <input value={cari} onChange={(e) => setCari(e.target.value)} placeholder="Cari mesin, line, atau divisi"
                        className="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm" />

                    <div className="flex gap-2 overflow-x-auto">
                        {['semua', 'belum', 'sebagian', 'sudah'].map((f) => (
                            <button key={f} type="button" onClick={() => setFilter(f)}
                                className={`rounded-full px-3 py-1 text-xs font-semibold capitalize ${filter === f ? 'bg-blue-600 text-white' : 'bg-white text-slate-500'}`}>
                                {f}
                            </button>
                        ))}
                    </div>

                    <ul className="grid gap-2 md:grid-cols-2 2xl:grid-cols-3">
                        {list.map((s) => {
                            const st = status(s);
                            return (
                                <li key={s.id} className="rounded-lg bg-white px-3 py-2 shadow-sm">
                                    <div className="flex items-center justify-between gap-2">
                                        <p className="truncate text-xs font-semibold" title={s.nama}>{s.line} · {s.nama}</p>
                                        <span className={`shrink-0 rounded-full px-2 py-0.5 text-[10px] font-semibold ${BADGE[st][1]}`}>
                                            {bulanIni ? BADGE[st][0] : BADGE_BULAN[st]}{bulanIni && st === 'sebagian' && ` ${s.hari_ini}/${s.item_harian}`}
                                        </span>
                                    </div>
                                    <p className="text-[11px] text-slate-500">
                                        {s.divisi}, {s.persen === null ? 'belum ada hitungan' : `${s.persen}% terisi`}, dicek {s.hari_diisi} hari
                                        {s.abnormal > 0 && <span className="text-rose-600">, {s.abnormal} abnormality</span>}
                                    </p>
                                </li>
                            );
                        })}
                        {!list.length && <li className="col-span-full p-6 text-center text-xs text-slate-400">Tidak ada check sheet yang cocok.</li>}
                    </ul>
                </main>

                <button type="button" onClick={() => setScan(true)}
                    className="fixed bottom-4 left-4 right-4 z-30 px-6 sm:left-auto rounded-full bg-blue-600 py-3 text-sm font-bold text-white shadow-lg shadow-blue-600/30">
                    Scan barcode mesin
                </button>
            </div>

            {scan && <ScanModal onClose={() => setScan(false)} />}
        </>
    );
}