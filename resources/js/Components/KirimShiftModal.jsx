import React, { useEffect, useMemo, useState } from 'react';

// '-' = item tanpa shift (sama dengan CheckSheetMingguan::shiftKey di backend)
const labelShift = (s) => (s === '-' ? 'Tanpa shift' : /^shift/i.test(s) ? s : `Shift ${s}`);

export const daftarShift = (items = []) => {
    const set = new Set(items.map((i) => (String(i.shift ?? '').trim() || '-')));
    const hasil = [...set].sort((a, b) => a.localeCompare(b, undefined, { numeric: true }));

    return hasil.length ? hasil : ['-'];
};

export default function KirimShiftModal({
    open,
    shifts,          // contoh: ['1', '2', '3']
    checkSheetId,
    namaCheckSheet,
    periode,
    submitting = false,
    onCancel,
    onConfirm,       // dipanggil dengan array targets
}) {
    const [pilih, setPilih] = useState(shifts);

    useEffect(() => {
        if (open) setPilih(shifts);
    }, [open, shifts]);

    const semua = pilih.length === shifts.length;

    const toggle = (s) =>
        setPilih((lama) => (lama.includes(s) ? lama.filter((x) => x !== s) : [...lama, s]));

    const targets = useMemo(
        () => pilih.map((s) => ({ check_sheet_id: checkSheetId, shift: s })),
        [pilih, checkSheetId]
    );

    if (!open) return null;

    return (
        <div
            className="fixed inset-0 z-[100] flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm"
            onMouseDown={(e) => e.target === e.currentTarget && !submitting && onCancel()}
        >
            <div role="dialog" aria-modal="true" className="w-full max-w-md rounded-3xl bg-white p-6 shadow-2xl">
                <h2 className="text-lg font-extrabold text-slate-900">Kirim ke pimpinan?</h2>
                <p className="mt-1 text-sm text-slate-500">
                    {namaCheckSheet} · {periode}
                </p>

                <p className="mt-5 text-xs font-bold uppercase tracking-wide text-slate-400">Pilih shift</p>

                <div className="mt-2 space-y-2">
                    <button
                        type="button"
                        onClick={() => setPilih(semua ? [] : shifts)}
                        className={`flex w-full items-center gap-3 rounded-xl border px-4 py-3 text-left text-sm font-bold transition ${
                            semua ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                        }`}
                    >
                        <span className={`flex h-5 w-5 items-center justify-center rounded-md border ${semua ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-300'}`}>
                            {semua && '✓'}
                        </span>
                        Semua shift ({shifts.length})
                    </button>

                    {shifts.map((s) => {
                        const aktif = pilih.includes(s);

                        return (
                            <button
                                key={s}
                                type="button"
                                onClick={() => toggle(s)}
                                aria-pressed={aktif}
                                className={`flex w-full items-center gap-3 rounded-xl border px-4 py-3 text-left text-sm font-semibold transition ${
                                    aktif ? 'border-blue-500 bg-blue-50 text-blue-800' : 'border-slate-200 text-slate-700 hover:bg-slate-50'
                                }`}
                            >
                                <span className={`flex h-5 w-5 items-center justify-center rounded-md border ${aktif ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300'}`}>
                                    {aktif && '✓'}
                                </span>
                                {labelShift(s)}
                            </button>
                        );
                    })}
                </div>

                <div className="mt-6 grid grid-cols-2 gap-3">
                    <button
                        type="button"
                        onClick={onCancel}
                        disabled={submitting}
                        className="rounded-xl border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-50 disabled:opacity-50"
                    >
                        Batal
                    </button>

                    <button
                        type="button"
                        onClick={() => onConfirm(targets)}
                        disabled={submitting || pilih.length === 0}
                        className="rounded-xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow-md hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
                    >
                        {submitting
                            ? 'Mengirim...'
                            : semua
                            ? 'Ya, Kirim Semua'
                            : `Ya, Kirim ${pilih.length} Shift`}
                    </button>
                </div>
            </div>
        </div>
    );
}