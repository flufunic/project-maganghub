import React, { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Html5Qrcode, Html5QrcodeSupportedFormats } from 'html5-qrcode';

const extractKode = (text) => {
    const value = String(text).trim();
    const match = value.match(/\/s\/([^/?#\s]+)/);
    return match ? decodeURIComponent(match[1]) : value;
};

export default function ScanModal({ onClose }) {
    const [error, setError] = useState('');
    const [kode, setKode] = useState('');
    const [processing, setProcessing] = useState(false);
    const lock = useRef(false);

    const submit = (value) => {
        const k = String(value || '').trim().toUpperCase();
        if (!k || lock.current) return;
        lock.current = true;
        setProcessing(true);
        setError('');

        router.post('/check-sheets/scan', { kode: k }, {
            preserveScroll: true,
            preserveState: true,
            onError: (e) => setError(e.kode || 'Barcode tidak valid.'),
            onFinish: () => {
                setProcessing(false);
                setTimeout(() => (lock.current = false), 1500);
            },
        });
    };

    useEffect(() => {
        const scanner = new Html5Qrcode('barcode-reader', {
            verbose: false,
            formatsToSupport: [
                Html5QrcodeSupportedFormats.QR_CODE,
                Html5QrcodeSupportedFormats.CODE_128,
            ],
        });

        const mulai = scanner.start(
            { facingMode: 'environment' },
            { fps: 15, qrbox: (w, h) => ({ width: Math.floor(w * 0.8), height: Math.floor(h * 0.7) }) },
            (text) => submit(extractKode(text)),
            () => {}
        );

        mulai.catch(() =>
            setError('Kamera tidak bisa dibuka. Izinkan akses kamera (harus HTTPS), atau ketik kodenya di bawah.')
        );

        return () => {
            mulai.then(() => scanner.stop()).then(() => scanner.clear()).catch(() => {});
        };
    }, []);

    return (
        <div className="fixed inset-0 z-50 flex items-end justify-center bg-slate-950/70 sm:items-center" onClick={onClose}>
            <div className="w-full max-w-md rounded-t-2xl bg-white p-4 sm:rounded-2xl" onClick={(e) => e.stopPropagation()}>
                <div className="mb-3 flex items-center justify-between">
                    <h2 className="text-sm font-bold text-slate-900">Scan barcode mesin</h2>
                    <button type="button" onClick={onClose} className="rounded-lg px-3 py-1 text-xs font-semibold text-slate-500 hover:bg-slate-100">
                        Tutup
                    </button>
                </div>

                <div id="barcode-reader" className="min-h-[220px] overflow-hidden rounded-xl bg-slate-950" />

                {processing && <p className="mt-2 text-xs text-blue-600">Memeriksa barcode...</p>}
                {error && <p className="mt-2 rounded-lg bg-red-50 p-2 text-xs text-red-600">{error}</p>}

                <form onSubmit={(e) => { e.preventDefault(); submit(kode); }} className="mt-3 flex gap-2">
                    <input
                        value={kode}
                        onChange={(e) => setKode(e.target.value)}
                        placeholder="Atau ketik kode mesin"
                        className="min-w-0 flex-1 rounded-lg border border-slate-200 px-3 py-2 text-sm uppercase placeholder:normal-case"
                    />
                    <button disabled={!kode.trim() || processing} className="rounded-lg bg-blue-600 px-4 text-sm font-semibold text-white disabled:opacity-50">
                        Buka
                    </button>
                </form>
            </div>
        </div>
    );
}