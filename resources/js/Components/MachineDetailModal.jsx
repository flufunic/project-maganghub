import React, { useEffect, useState } from 'react';
import axios from 'axios';
import QRCode from 'qrcode';

const ICONS = {
    close: { sw: 2, paths: ['M6 6l12 12M18 6L6 18'] },
    qr: {
        paths: [
            'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4z',
            'M14 14h2v2h-2zM18 14h2v2h-2zM14 18h2v2h-2zM18 18h2v2h-2z',
        ],
    },
    print: {
        paths: [
            'M6 9V3.75h12V9M6 18H4.5A1.5 1.5 0 013 16.5v-6A1.5 1.5 0 014.5 9h15a1.5 1.5 0 011.5 1.5v6a1.5 1.5 0 01-1.5 1.5H18',
            'M6 14h12v6.75H6z',
        ],
    },
    layers: { paths: ['M12 3l9 5-9 5-9-5 9-5z', 'M3 13l9 5 9-5'] },
};

function Icon({ type, className = 'h-4 w-4' }) {
    const icon = ICONS[type];
    if (!icon) return null;
    return (
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth={icon.sw ?? 1.8}
            strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true">
            {icon.paths.map((d, i) => <path key={i} d={d} />)}
        </svg>
    );
}

function Info({ label, value, mono = false, wide = false }) {
    const kosong = value === null || value === undefined || value === '';
    return (
        <div className={`min-w-0 rounded-xl bg-white px-3 py-2.5 ring-1 ring-slate-100 ${wide ? 'sm:col-span-2' : ''}`}>
            <p className="text-[11px] font-medium text-slate-400">{label}</p>
            <p className={`mt-0.5 break-words text-sm font-semibold text-slate-700 ${mono ? 'font-mono' : ''}`}>
                {kosong ? '-' : value}
            </p>
        </div>
    );
}

const selectCls =
    'h-9 cursor-pointer rounded-lg border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-700 outline-none transition hover:border-slate-300 focus:border-blue-500 focus:ring-4 focus:ring-blue-500/10';

export default function MachineDetailModal({ unit, zonaOptions = [], canEdit = false, onClose, onChanged }) {
    const [qr, setQr] = useState('');
    const [zona, setZona] = useState(unit.zona ?? '');
    const [zonaNow, setZonaNow] = useState(unit.zona ?? null);
    const [saving, setSaving] = useState(false);
    const [pesan, setPesan] = useState(null);

    const kode = String(unit.barcode || unit.no_kontrol || '');

    useEffect(() => {
        let batal = false;
        QRCode.toDataURL(kode || ' ', {
            errorCorrectionLevel: 'H',
            margin: 1,
            width: 480,
            color: { dark: '#0a1a4d', light: '#ffffff' },
        }).then((u) => !batal && setQr(u));
        return () => {
            batal = true;
        };
    }, [kode]);

    useEffect(() => {
        const onKey = (e) => e.key === 'Escape' && onClose();
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [onClose]);

    const labelZona = (k) => zonaOptions.find((z) => z.kode === String(k))?.label ?? `Zona ${k}`;

    const simpanZona = async () => {
        setSaving(true);
        setPesan(null);
        try {
            await axios.post(
                '/machines/zona',
                { ids: [unit.id], zona },
                { headers: { Accept: 'application/json' } }
            );
            setZonaNow(zona || null);
            setPesan({ tone: 'ok', teks: zona ? `Diset ke ${labelZona(zona)}.` : 'Zona dikosongkan.' });
            onChanged?.();
        } catch (err) {
            setPesan({
                tone: 'err',
                teks: err.response?.data?.errors?.zona?.[0] || err.response?.data?.message || 'Gagal menyimpan zona.',
            });
        } finally {
            setSaving(false);
        }
    };

    const cetak = () => {
        const p = new URLSearchParams();
        p.append('ids[]', unit.id);
        window.open(`/machines/print-barcodes?${p.toString()}`, '_blank');
    };

    const label = `${unit.no_kontrol}${unit.nama_mesin ? ` - ${unit.nama_mesin}` : ''}`;

    return (
        <div
            className="idx-fade fixed inset-0 z-[120] flex items-center justify-center bg-slate-950/50 px-4 py-6 backdrop-blur-sm"
            onMouseDown={(e) => e.target === e.currentTarget && onClose()}
        >
            <style>{`
                @keyframes dmFade { from { opacity: 0; } to { opacity: 1; } }
                @keyframes dmPop { from { opacity: 0; transform: translateY(14px) scale(.96); } to { opacity: 1; transform: translateY(0) scale(1); } }
                .idx-fade { animation: dmFade .25s ease-out both; }
                .dm-pop { animation: dmPop .4s cubic-bezier(.22,1,.36,1) both; }
                @media (prefers-reduced-motion: reduce) { .idx-fade, .dm-pop { animation: none !important; } }
            `}</style>

            <div className="dm-pop flex max-h-full w-full max-w-4xl flex-col overflow-hidden rounded-3xl border border-white/60 bg-white shadow-2xl shadow-slate-950/30">
                {/* HEADER */}
                <div className="flex items-start justify-between border-b border-slate-100 px-6 py-5">
                    <div className="flex min-w-0 items-center gap-3">
                        <div className="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-50 to-indigo-100 text-blue-600">
                            <Icon type="qr" className="h-5 w-5" />
                        </div>
                        <div className="min-w-0">
                            <h2 className="truncate text-base font-bold text-slate-900">Detail Mesin</h2>
                            <p className="mt-0.5 truncate font-mono text-xs text-slate-500">{unit.no_kontrol}</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        aria-label="Tutup"
                        className="flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-slate-400 transition hover:bg-slate-100 hover:text-slate-600"
                    >
                        <Icon type="close" className="h-4 w-4" />
                    </button>
                </div>

                <div className="grid gap-5 overflow-y-auto bg-slate-50/60 px-6 py-5 md:grid-cols-[1fr_260px]">
                    {/* DATA */}
                    <div className="space-y-4">
                        <div className="grid grid-cols-1 gap-2.5 rounded-2xl border border-slate-100 bg-slate-100/60 p-3 sm:grid-cols-2">
                            <Info label="Nomor Mesin" value={unit.no_kontrol} mono />
                            <Info label="Nama Mesin" value={unit.nama_mesin} />
                            <Info label="Plant" value={unit.plant} />
                            <Info label="Nomor Aset" value={unit.no_asset} />
                            <Info label="Urutan Aset" value={unit.urutan} />
                            <Info label="Tipe Mesin" value={unit.tipe_mesin} />
                            <Info label="Merek" value={unit.brand} />
                            <Info label="Post No" value={unit.post_no} />
                            <Info label="Line" value={unit.line} />
                            <Info label="Penempatan" value={unit.placement_status} />
                            <Info label="Kategori" value={unit.kategori} />
                            <Info label="Divisi" value={unit.divisi ? `${unit.divisi}${unit.divisi_kode ? ` (${unit.divisi_kode})` : ''}` : ''} />
                            <Info label="Tahun" value={unit.tahun} />
                            <Info label="Status" value={unit.is_active ? 'Aktif' : 'Nonaktif'} />
                            <Info label="Zona" value={zonaNow ? labelZona(zonaNow) : 'Belum ada zona'} />
                            <Info label="Label Mesin" value={label} wide />
                        </div>

                        {canEdit && (
                            <div className="rounded-2xl border border-violet-100 bg-violet-50/60 p-4">
                                <div className="flex items-center gap-2">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-lg bg-violet-100 text-violet-600">
                                        <Icon type="layers" className="h-4 w-4" />
                                    </span>
                                    <h3 className="text-sm font-bold text-slate-800">Atur zona unit ini</h3>
                                </div>

                                <div className="mt-3 flex flex-wrap items-center gap-2">
                                    <select value={zona} onChange={(e) => setZona(e.target.value)} className={`${selectCls} min-w-[200px]`}>
                                        <option value="">Kosongkan zona</option>
                                        {zonaOptions.map((z) => (
                                            <option key={z.kode} value={z.kode}>{z.label}</option>
                                        ))}
                                    </select>
                                    <button
                                        type="button"
                                        onClick={simpanZona}
                                        disabled={saving}
                                        className="h-9 cursor-pointer rounded-lg bg-violet-600 px-4 text-xs font-semibold text-white shadow-sm transition hover:bg-violet-700 disabled:cursor-not-allowed disabled:opacity-50"
                                    >
                                        {saving ? 'Menyimpan…' : 'Simpan zona'}
                                    </button>
                                    {pesan && (
                                        <span className={`text-xs font-semibold ${pesan.tone === 'ok' ? 'text-emerald-600' : 'text-red-600'}`}>
                                            {pesan.teks}
                                        </span>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>

                    {/* QR */}
                    <div className="h-fit rounded-2xl border border-slate-100 bg-white p-4 text-center shadow-sm">
                        <p className="text-sm font-bold text-slate-800">QR Mesin</p>
                        <div className="mx-auto mt-3 aspect-square w-full max-w-[220px] overflow-hidden rounded-xl bg-white ring-1 ring-slate-100">
                            {qr && <img src={qr} alt={`QR ${unit.no_kontrol}`} className="h-full w-full object-contain" />}
                        </div>
                        <p className="mt-3 break-all rounded-lg bg-slate-50 px-2 py-1.5 font-mono text-[11px] text-slate-500">{kode}</p>
                        <p className="mt-2 text-[11px] text-slate-400">Isi QR sama dengan QR di QMOS.</p>
                    </div>
                </div>

                {/* FOOTER */}
                <div className="flex items-center justify-end gap-2 border-t border-slate-100 bg-white px-6 py-4">
                    <button
                        type="button"
                        onClick={onClose}
                        className="cursor-pointer rounded-xl px-4 py-2.5 text-sm font-semibold text-slate-600 transition hover:bg-slate-100"
                    >
                        Tutup
                    </button>
                    <button
                        type="button"
                        onClick={cetak}
                        className="inline-flex cursor-pointer items-center gap-2 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-sm font-semibold text-white shadow-md shadow-blue-500/30 transition-all duration-200 hover:-translate-y-0.5 hover:shadow-lg"
                    >
                        <Icon type="print" className="h-4 w-4" />
                        Cetak Label QR
                    </button>
                </div>
            </div>
        </div>
    );
}