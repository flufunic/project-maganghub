import Sidebar from '@/Components/Sidebar';
import HamburgerBadge from '@/Components/HamburgerBadge';
import NotifPengiriman from '@/Components/NotifPengiriman';
import React, { useEffect, useMemo, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';

/* ================================================================
| ICON
================================================================ */
const ICONS = {
    menu: ['M4 6h16M4 12h16M4 18h16'],
    send: ['M22 2 11 13', 'm22 2-7 20-4-9-9-4Z'],
    history: ['M12 6v6h4.5m4.5 0a9 9 0 11-18 0 9 9 0 0118 0z'],
    scan: [
        'M4 8V6a2 2 0 012-2h2',
        'M16 4h2a2 2 0 012 2v2',
        'M20 16v2a2 2 0 01-2 2h-2',
        'M8 20H6a2 2 0 01-2-2v-2',
        'M4 12h16',
    ],
    pin: [
        'M12 21s7-5.6 7-11a7 7 0 10-14 0c0 5.4 7 11 7 11z',
        'M12 12.5a2.5 2.5 0 100-5 2.5 2.5 0 000 5z',
    ],
    clipboard: ['M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2', 'M9 3h6v4H9z', 'M9 12h6M9 16h6'],
    eye: [
        'M2.036 12.322a1.012 1.012 0 010-.644C3.423 7.51 7.36 4.5 12 4.5c4.64 0 8.577 3.01 9.964 7.178.05.153.05.316 0 .469C20.577 16.49 16.64 19.5 12 19.5c-4.64 0-8.577-3.01-9.964-7.178z',
        'M15 12a3 3 0 11-6 0 3 3 0 016 0z',
    ],
    layers: ['M12 2l10 5-10 5L2 7z', 'M2 17l10 5 10-5', 'M2 12l10 5 10-5'],
    chevron: ['m9 18 6-6-6-6'],
    close: ['M18 6 6 18M6 6l12 12'],
    check: ['M5 12l4 4L19 6'],
    alert: ['M12 9v4m0 4h.01', 'M10.3 3.9 2.6 17.2A2 2 0 004.3 20h15.4a2 2 0 001.7-2.8L13.7 3.9a2 2 0 00-3.4 0z'],
    info: ['M12 11v5M12 8h.01', 'M12 21a9 9 0 100-18 9 9 0 000 18z'],
};

function Icon({ name, className = 'h-4 w-4', strokeWidth = 1.8 }) {
    const paths = ICONS[name];
    if (!paths) return null;

    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={strokeWidth}
            strokeLinecap="round"
            strokeLinejoin="round"
            className={className}
            aria-hidden="true"
        >
            {paths.map((path, index) => (
                <path key={index} d={path} />
            ))}
        </svg>
    );
}

function Spinner({ className = 'h-4 w-4' }) {
    return (
        <svg viewBox="0 0 24 24" fill="none" className={`animate-spin ${className}`} aria-hidden="true">
            <circle cx="12" cy="12" r="9" stroke="currentColor" strokeWidth="3" className="opacity-25" />
            <path d="M21 12a9 9 0 00-9-9" stroke="currentColor" strokeWidth="3" strokeLinecap="round" />
        </svg>
    );
}

/* ================================================================
| HELPER
================================================================ */
const pad = (number) => String(number).padStart(2, '0');

const formatYmd = (date) =>
    `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;

// "CHECK SHEET PREDIKTIF MAINTENANCE (...) Eq. Mixing Head"
//  -> "Checksheet Prediktif Mesin Mixing Head"
const namaPendek = (nama = '') => {
    const m = nama.match(/\bEq\.?\s*(.+)$/i);
    if (!m) return nama;

    const prefix = /prediktif/i.test(nama) ? 'Checksheet Prediktif' : 'Checksheet';
    return `${prefix} Mesin ${m[1].trim()}`;
};

const hitungMingguIni = () => {
    const senin = new Date();
    senin.setHours(0, 0, 0, 0);
    senin.setDate(senin.getDate() - ((senin.getDay() + 6) % 7));

    const minggu = new Date(senin);
    minggu.setDate(senin.getDate() + 6);

    const pendek = { day: 'numeric', month: 'short' };

    return {
        mulai: formatYmd(senin),
        label: `${senin.toLocaleDateString('id-ID', pendek)} – ${minggu.toLocaleDateString('id-ID', {
            ...pendek,
            year: 'numeric',
        })}`,
    };
};

// '-' = item tanpa shift (sama dengan shiftKey di backend)
const normShift = (s) => String(s ?? '').trim() || '-';

const labelShift = (s) => (s === '-' ? 'Tanpa shift' : /^shift/i.test(s) ? s : `Shift ${s}`);

// daftar shift unik dari item-item sebuah check sheet, contoh: ['A', 'B']
const daftarShift = (items = []) => {
    const hasil = [...new Set(items.map((i) => normShift(i.shift)))].sort((a, b) =>
        a.localeCompare(b, undefined, { numeric: true })
    );

    return hasil.length ? hasil : ['-'];
};

/* ================================================================
| STYLE CLASS
================================================================ */
const cardClass =
    'rounded-3xl border border-slate-200/70 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04),0_16px_48px_-12px_rgba(15,23,42,0.10)]';

const buttonBase =
    'inline-flex h-10 items-center justify-center gap-2 rounded-xl px-4 text-xs font-bold outline-none transition-all duration-200 active:scale-[0.97] focus-visible:ring-4 disabled:cursor-not-allowed disabled:opacity-60';

const successButton = `${buttonBase} bg-emerald-600 text-white shadow-md shadow-emerald-600/20 hover:bg-emerald-700 focus-visible:ring-emerald-500/30`;
const secondaryButton = `${buttonBase} border border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50 focus-visible:ring-slate-300/50`;

/* ================================================================
| MAIN
================================================================ */
export default function Index({ checkSheets = [], checkSheet = null, line, flash }) {
    const { auth, errors } = usePage().props;

    const role = auth?.user?.role;
    const bolehKirim = !role || role === 'admin';
    const bolehKelola = !role || role === 'admin' || role === 'pimpinan';

    // Kalau controller mengirim 1 mesin (?mesin=ID), tampilkan hanya mesin itu.
    const tunggal = Boolean(checkSheet);
    const daftar = tunggal ? [checkSheet] : checkSheets;

    const [showSidebar, setShowSidebar] = useState(false);
    const [toast, setToast] = useState(null);
    const [showKirim, setShowKirim] = useState(false);
    const [sending, setSending] = useState(false);
    const [pilihKirim, setPilihKirim] = useState([]); // daftar key "checkSheetId|shift"

    const mingguIni = hitungMingguIni();

    const notify = (type, message) => setToast({ id: Date.now(), type, message });

    // Satu opsi = satu pasangan (check sheet, shift)
    const opsiKirim = useMemo(
        () =>
            daftar.flatMap((cs) =>
                daftarShift(cs.items).map((shift) => ({
                    key: `${cs.id}|${shift}`,
                    check_sheet_id: cs.id,
                    shift,
                    nama: namaPendek(cs.nama_checksheet),
                    label: labelShift(shift),
                }))
            ),
        [daftar]
    );

    const semuaDipilih = opsiKirim.length > 0 && pilihKirim.length === opsiKirim.length;

    const toggleKirim = (key) =>
        setPilihKirim((lama) => (lama.includes(key) ? lama.filter((k) => k !== key) : [...lama, key]));

    const bukaKirim = () => {
        setPilihKirim(opsiKirim.map((o) => o.key)); // default: semua shift tercentang
        setShowKirim(true);
    };

    /* ---------------- TOAST ---------------- */
    useEffect(() => {
        if (flash?.success) notify('success', flash.success);
    }, [flash]);

    useEffect(() => {
        if (errors?.pengiriman) notify('error', errors.pengiriman);
    }, [errors]);

    useEffect(() => {
        if (!toast) return;
        const timer = setTimeout(() => setToast(null), 4500);
        return () => clearTimeout(timer);
    }, [toast]);

    /* ---------------- MODAL: Esc + kunci scroll ---------------- */
    useEffect(() => {
        if (!showKirim) return undefined;

        const sebelumnya = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const onKey = (event) => {
            if (event.key === 'Escape' && !sending) setShowKirim(false);
        };

        window.addEventListener('keydown', onKey);

        return () => {
            document.body.style.overflow = sebelumnya;
            window.removeEventListener('keydown', onKey);
        };
    }, [showKirim, sending]);

    /* ---------------- KIRIM LAPORAN MINGGUAN ---------------- */
    const handleKirim = () => {
        if (sending) return;

        const targets = opsiKirim
            .filter((o) => pilihKirim.includes(o.key))
            .map((o) => ({ check_sheet_id: o.check_sheet_id, shift: o.shift }));

        if (targets.length === 0) {
            notify('error', 'Pilih minimal satu shift.');
            return;
        }

        router.post(
            '/check-sheet-pengiriman',
            { minggu_mulai: mingguIni.mulai, targets },
            {
                preserveScroll: true,
                onStart: () => setSending(true),
                onError: (responseErrors) => {
                    notify(
                        'error',
                        responseErrors?.pengiriman ||
                            responseErrors?.targets ||
                            responseErrors?.minggu_mulai ||
                            'Pengiriman gagal. Silakan coba kembali.'
                    );
                },
                onSuccess: () => {
                    setShowKirim(false);
                    notify('success', 'Check Sheet berhasil dikirim ke pimpinan.');
                },
                onFinish: () => setSending(false),
            }
        );
    };

    const lokasi = `${line?.divisi?.nama_divisi || '-'} / ${line?.nama_line || '-'}`;

    return (
        <>
            <Head title="Check Sheet Prediktif" />

            <style>{`
                @keyframes pageEnter { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: none; } }
                @keyframes overlayEnter { from { opacity: 0; } to { opacity: 1; } }
                @keyframes modalEnter {
                    0% { opacity: 0; transform: translateY(24px) scale(.95); }
                    60% { opacity: 1; transform: translateY(-3px) scale(1.01); }
                    100% { opacity: 1; transform: none; }
                }
                @keyframes toastEnter { from { opacity: 0; transform: translateX(28px) scale(.97); } to { opacity: 1; transform: none; } }
                @keyframes toastProgress { from { transform: scaleX(1); } to { transform: scaleX(0); } }

                .page-enter { animation: pageEnter .5s cubic-bezier(.22,1,.36,1) both; }
                .overlay-enter { animation: overlayEnter .2s ease-out both; }
                .modal-enter { animation: modalEnter .38s cubic-bezier(.22,1,.36,1) both; }
                .toast-enter { animation: toastEnter .35s cubic-bezier(.22,1,.36,1) both; }
                .toast-progress { animation: toastProgress 4.5s linear both; transform-origin: left; }

                @media (prefers-reduced-motion: reduce) {
                    .page-enter, .overlay-enter, .modal-enter, .toast-enter, .toast-progress { animation: none !important; }
                }
            `}</style>

            <Sidebar open={showSidebar} onClose={() => setShowSidebar(false)} />

            <div className="relative flex min-h-screen flex-col overflow-x-hidden bg-slate-100">
                <div className="pointer-events-none fixed inset-0 overflow-hidden">
                    <div className="absolute -right-40 -top-40 h-[480px] w-[480px] rounded-full bg-blue-200/40 blur-[110px]" />
                    <div className="absolute -bottom-48 -left-32 h-[420px] w-[420px] rounded-full bg-indigo-200/30 blur-[110px]" />
                </div>

                {/* HEADER */}
                <header className="sticky top-0 z-40 bg-[#071735] shadow-lg shadow-slate-950/10">
                    <div className="mx-auto flex w-full max-w-[1800px] items-center gap-3 px-4 py-3 sm:px-6">
                        <button
                            type="button"
                            onClick={() => setShowSidebar(true)}
                            title="Buka menu"
                            aria-label="Buka menu"
                            className="relative flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white/10 text-white outline-none transition hover:bg-white/20 active:scale-95 focus-visible:ring-4 focus-visible:ring-white/30"
                        >
                            <Icon name="menu" className="h-5 w-5" />
                            <HamburgerBadge open={showSidebar} />
                        </button>

                        <div className="min-w-0">
                            <h1 className="truncate text-sm font-bold tracking-wide text-white sm:text-base">
                                Check Sheet Prediktif
                            </h1>
                            <p className="mt-0.5 truncate text-[11px] font-medium text-blue-200/80 sm:text-xs">
                                {line?.divisi?.nama_divisi || 'Divisi'}
                                <span className="mx-1.5 text-white/30">/</span>
                                {line?.nama_line || 'Line'}
                            </p>
                        </div>

                        <div className="ml-auto flex items-center gap-2">{bolehKirim && <NotifPengiriman />}</div>
                    </div>
                </header>

                {/* MAIN */}
                <main className="relative z-10 mx-auto w-full max-w-[1800px] flex-1 px-4 py-6 sm:px-6 lg:py-8">
                    <div className="page-enter">
                        <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                            <div>
                                <h2 className="text-xl font-extrabold tracking-tight text-slate-900 sm:text-2xl">
                                    {tunggal
                                        ? namaPendek(checkSheet.nama_checksheet)
                                        : `Check Sheet ${line?.nama_line}`}
                                </h2>
                                <p className="mt-1 text-xs text-slate-500 sm:text-sm">
                                    {tunggal
                                        ? 'Mesin hasil scan barcode. Buka untuk mulai mengisi.'
                                        : 'Pilih mesin / check sheet yang ingin diisi untuk line ini.'}
                                </p>
                            </div>

                            <div className="flex items-center gap-3 rounded-2xl bg-white px-4 py-3 shadow-sm ring-1 ring-slate-200/70">
                                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                                    <Icon name="clipboard" className="h-5 w-5" />
                                </span>
                                <div>
                                    <p className="text-[11px] font-semibold text-slate-400">Total dokumen</p>
                                    <p className="mt-0.5 text-xl font-black leading-none tabular-nums text-slate-800">
                                        {daftar.length}
                                    </p>
                                </div>
                            </div>
                        </div>

                        <section className={`${cardClass} overflow-hidden`}>
                            {/* LOKASI + AKSI */}
                            <div className="flex flex-col gap-4 border-b border-slate-100 p-4 sm:p-5 xl:flex-row xl:items-center xl:justify-between">
                                <div className="flex min-w-0 items-center gap-3">
                                    <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-blue-600">
                                        <Icon name="pin" className="h-5 w-5" />
                                    </span>
                                    <div className="min-w-0">
                                        <p className="text-[11px] font-semibold text-slate-400">Lokasi aktif</p>
                                        <p className="mt-0.5 truncate text-sm font-bold text-slate-800">{lokasi}</p>
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-2">
                                    {bolehKelola && (
                                        <Link href="/master/divisi" className={secondaryButton}>
                                            <Icon name="layers" className="h-4 w-4" />
                                            Kelola di Master Data
                                        </Link>
                                    )}

                                    {bolehKirim && (
                                        <>
                                            <Link href="/check-sheet-pengiriman/riwayat" className={secondaryButton}>
                                                <Icon name="history" className="h-4 w-4" />
                                                Riwayat Kirim
                                            </Link>

                                            <button type="button" onClick={bukaKirim} className={successButton}>
                                                <Icon name="send" className="h-4 w-4" />
                                                Kirim ke Pimpinan
                                            </button>
                                        </>
                                    )}

                                    <Link href="/check-sheets" className={secondaryButton}>
                                        <Icon name="scan" className="h-4 w-4" />
                                        Scan Ulang
                                    </Link>
                                </div>
                            </div>

                            {/* DAFTAR CHECK SHEET (1 mesin kalau hasil scan mesin) */}
                            {daftar.length > 0 ? (
                                <ul className="divide-y divide-slate-100">
                                    {daftar.map((cs, index) => (
                                        <li key={cs.id}>
                                            <Link
                                                href={`/check-sheets/${cs.id}?line_id=${line?.id ?? ''}`}
                                                className="group flex items-center gap-4 px-4 py-4 transition-colors hover:bg-blue-50/50 sm:px-5"
                                            >
                                                <span className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-slate-100 text-xs font-bold tabular-nums text-slate-500 transition group-hover:bg-blue-100 group-hover:text-blue-700">
                                                    {index + 1}
                                                </span>

                                                <div className="min-w-0 flex-1">
                                                    <p className="text-sm font-bold leading-snug text-slate-800">
                                                        {namaPendek(cs.nama_checksheet)}
                                                    </p>
                                                    <p className="mt-0.5 font-mono text-[11px] font-semibold text-slate-400">
                                                        {cs.nomor_dokumen}
                                                    </p>
                                                </div>

                                                <span className="hidden items-center gap-1.5 rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-700 ring-1 ring-inset ring-amber-200/70 sm:inline-flex">
                                                    <Icon name="eye" className="h-4 w-4" />
                                                    Buka
                                                </span>

                                                <Icon
                                                    name="chevron"
                                                    className="h-4 w-4 shrink-0 text-slate-300 transition group-hover:translate-x-0.5 group-hover:text-blue-600"
                                                />
                                            </Link>
                                        </li>
                                    ))}
                                </ul>
                            ) : (
                                <div className="px-6 py-16 text-center">
                                    <div className="mx-auto flex max-w-xs flex-col items-center">
                                        <div className="mb-4 flex h-14 w-14 items-center justify-center rounded-2xl bg-slate-100 text-slate-400">
                                            <Icon name="clipboard" className="h-7 w-7" />
                                        </div>
                                        <p className="text-sm font-bold text-slate-700">Belum ada Check Sheet</p>
                                        <p className="mt-1 text-xs leading-relaxed text-slate-400">
                                            Line ini belum punya check sheet. Tambahkan lewat Master Data.
                                        </p>
                                        {bolehKelola && (
                                            <Link href="/master/divisi" className={`${secondaryButton} mt-5`}>
                                                <Icon name="layers" className="h-4 w-4" />
                                                Buka Master Data
                                            </Link>
                                        )}
                                    </div>
                                </div>
                            )}

                            <div className="border-t border-slate-100 px-4 py-3 sm:px-5">
                                <p className="text-[11px] text-slate-500">
                                    Menampilkan <span className="font-bold text-slate-700">{daftar.length}</span> dokumen
                                    check sheet
                                </p>
                            </div>
                        </section>
                    </div>
                </main>

                <footer className="relative z-10 mt-auto border-t border-slate-200/80 bg-white/60 backdrop-blur">
                    <div className="mx-auto flex max-w-[1800px] items-center justify-center px-6 py-3 text-center">
                        <p className="text-[11px] font-medium text-slate-400">
                            © {new Date().getFullYear()} Emma Sarkilla
                            <span className="mx-1.5 text-slate-300">·</span>
                            Check Sheet Prediktif
                        </p>
                    </div>
                </footer>
            </div>

            {/* MODAL KIRIM KE PIMPINAN */}
            {showKirim && (
                <div
                    className="overlay-enter fixed inset-0 z-[100] flex items-end justify-center bg-slate-950/50 backdrop-blur-md sm:items-center sm:p-4"
                    onMouseDown={(event) => {
                        if (event.target === event.currentTarget && !sending) setShowKirim(false);
                    }}
                >
                    <div
                        role="dialog"
                        aria-modal="true"
                        aria-labelledby="kirim-modal-title"
                        className="modal-enter w-full max-w-md overflow-hidden rounded-t-3xl bg-white shadow-2xl shadow-slate-950/30 sm:rounded-3xl"
                    >
                        <div className="relative px-6 pb-2 pt-7 text-center">
                            <button
                                type="button"
                                disabled={sending}
                                onClick={() => setShowKirim(false)}
                                className="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-full text-slate-400 transition hover:bg-slate-100 hover:text-slate-600 disabled:opacity-40"
                                aria-label="Tutup"
                            >
                                <Icon name="close" className="h-4 w-4" />
                            </button>

                            <div className="mx-auto flex h-16 w-16 items-center justify-center rounded-full bg-emerald-50 ring-8 ring-emerald-50/60">
                                <span className="flex h-11 w-11 items-center justify-center rounded-full bg-emerald-600 text-white shadow-lg shadow-emerald-600/30">
                                    <Icon name="send" className="h-5 w-5" />
                                </span>
                            </div>

                            <h2 id="kirim-modal-title" className="mt-5 text-lg font-extrabold tracking-tight text-slate-900">
                                Kirim ke pimpinan?
                            </h2>

                            <p className="mx-auto mt-2 max-w-sm text-sm leading-relaxed text-slate-500">
                                Pilih shift yang akan dikirim. Rekap check sheet dan abnormality minggu ini akan
                                diperiksa pimpinan.
                            </p>
                        </div>

                        {/* PERIODE */}
                        <div className="mx-6 mt-4 flex items-center gap-3 rounded-2xl border border-slate-200 bg-slate-50 px-4 py-3">
                            <span className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white text-emerald-600 shadow-sm ring-1 ring-slate-200">
                                <Icon name="history" className="h-5 w-5" />
                            </span>
                            <div className="min-w-0">
                                <p className="text-[11px] font-semibold text-slate-400">Periode pengiriman</p>
                                <p className="mt-0.5 truncate text-sm font-bold text-slate-800">{mingguIni.label}</p>
                                <p className="text-[11px] text-slate-400">Senin sampai Minggu</p>
                            </div>
                        </div>

                        {/* PILIH SHIFT */}
                        <div className="mx-6 mt-4">
                            <div className="mb-2 flex items-center justify-between">
                                <p className="text-[11px] font-bold uppercase tracking-wide text-slate-400">
                                    Pilih shift
                                </p>

                                <button
                                    type="button"
                                    disabled={sending}
                                    onClick={() =>
                                        setPilihKirim(semuaDipilih ? [] : opsiKirim.map((o) => o.key))
                                    }
                                    className="text-xs font-bold text-emerald-700 hover:underline disabled:opacity-50"
                                >
                                    {semuaDipilih ? 'Batal pilih semua' : 'Pilih semua'}
                                </button>
                            </div>

                            <div className="max-h-56 space-y-2 overflow-y-auto pr-1">
                                {opsiKirim.map((o) => {
                                    const aktif = pilihKirim.includes(o.key);

                                    return (
                                        <button
                                            key={o.key}
                                            type="button"
                                            disabled={sending}
                                            aria-pressed={aktif}
                                            onClick={() => toggleKirim(o.key)}
                                            className={`flex w-full items-center gap-3 rounded-xl border px-4 py-2.5 text-left text-sm transition ${
                                                aktif
                                                    ? 'border-emerald-500 bg-emerald-50 text-emerald-900'
                                                    : 'border-slate-200 bg-white text-slate-700 hover:bg-slate-50'
                                            }`}
                                        >
                                            <span
                                                className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-md border text-white ${
                                                    aktif
                                                        ? 'border-emerald-600 bg-emerald-600'
                                                        : 'border-slate-300 bg-white'
                                                }`}
                                            >
                                                {aktif && <Icon name="check" className="h-3.5 w-3.5" strokeWidth={3} />}
                                            </span>

                                            <span className="min-w-0 flex-1 truncate font-semibold">
                                                {daftar.length > 1 ? `${o.nama} · ` : ''}
                                                {o.label}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>
                        </div>

                        <div className="mx-6 mt-3 flex items-start gap-2 text-[11px] leading-relaxed text-slate-500">
                            <Icon name="info" className="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-500" />
                            Tiap shift dikirim sebagai satu pengiriman terpisah. Shift yang sudah terkirim akan
                            dilewati.
                        </div>

                        <div className="mt-6 grid grid-cols-2 gap-3 px-6 pb-6">
                            <button type="button" disabled={sending} onClick={() => setShowKirim(false)} className={`${secondaryButton} h-11`}>
                                Batal
                            </button>

                            <button
                                type="button"
                                disabled={sending || pilihKirim.length === 0}
                                onClick={handleKirim}
                                className={`${successButton} h-11`}
                            >
                                {sending ? (
                                    <>
                                        <Spinner />
                                        Mengirim...
                                    </>
                                ) : (
                                    <>
                                        <Icon name="send" className="h-4 w-4" />
                                        {semuaDipilih ? 'Ya, Kirim Semua' : `Ya, Kirim ${pilihKirim.length}`}
                                    </>
                                )}
                            </button>
                        </div>
                    </div>
                </div>
            )}

            {/* TOAST */}
            {toast && (
                <div
                    key={toast.id}
                    role="status"
                    aria-live="polite"
                    className="toast-enter fixed right-4 top-4 z-[120] w-[360px] max-w-[calc(100vw-2rem)] overflow-hidden rounded-2xl bg-white shadow-2xl shadow-slate-950/25 ring-1 ring-slate-200/80 sm:right-5 sm:top-5"
                >
                    <div className="flex items-start gap-3 p-3.5">
                        <span
                            className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-xl ${
                                toast.type === 'error' ? 'bg-red-50 text-red-600' : 'bg-emerald-50 text-emerald-600'
                            }`}
                        >
                            <Icon name={toast.type === 'error' ? 'alert' : 'check'} className="h-4 w-4" />
                        </span>

                        <div className="min-w-0 flex-1 pt-0.5">
                            <p className="text-sm font-bold text-slate-800">
                                {toast.type === 'error' ? 'Terjadi kesalahan' : 'Berhasil'}
                            </p>
                            <p className="mt-0.5 break-words text-sm leading-snug text-slate-500">{toast.message}</p>
                        </div>

                        <button
                            type="button"
                            onClick={() => setToast(null)}
                            aria-label="Tutup notifikasi"
                            className="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-slate-300 transition hover:bg-slate-100 hover:text-slate-500"
                        >
                            <Icon name="close" className="h-3.5 w-3.5" />
                        </button>
                    </div>

                    <div className="h-1 bg-slate-100">
                        <div
                            className={`toast-progress h-full w-full ${
                                toast.type === 'error' ? 'bg-red-500' : 'bg-emerald-500'
                            }`}
                        />
                    </div>
                </div>
            )}
        </>
    );
}