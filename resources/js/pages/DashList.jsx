import React from 'react';

/* ------------------------------------------------------------------
| Warna & seri status jadwal (dipakai Preventif, Overhaul, Check Sheet Plan/Act)
------------------------------------------------------------------ */
export const ST = {
    tepat: '#10b981', // selesai sesuai jadwal
    telat: '#f59e0b', // selesai, tapi terlambat (kendala)
    awal: '#6366f1', // selesai lebih awal dari jadwal
    tanpa: '#38bdf8', // dikerjakan tanpa jadwal
    overdue: '#ef4444', // lewat jadwal, belum dikerjakan
    upcoming: '#cbd5e1', // belum waktunya
};

export const STATUS_LEGEND = [
    { label: 'Tepat waktu', color: ST.tepat },
    { label: 'Terlambat', color: ST.telat },
    { label: 'Lebih awal', color: ST.awal },
    { label: 'Di luar jadwal', color: ST.tanpa },
    { label: 'Belum dikerjakan', color: ST.overdue },
    { label: 'Belum waktunya', color: ST.upcoming },
];

const n = (v) => Number(v || 0);

// items: array dengan field tepat, terlambat, lebih_awal, tanpa_jadwal, overdue, upcoming
export const statusSeries = (items) => [
    { name: 'Tepat waktu', type: 'bar', color: ST.tepat, values: items.map((i) => n(i.tepat)) },
    { name: 'Terlambat', type: 'bar', color: ST.telat, values: items.map((i) => n(i.terlambat)) },
    { name: 'Lebih awal', type: 'bar', color: ST.awal, values: items.map((i) => n(i.lebih_awal)) },
    { name: 'Di luar jadwal', type: 'bar', color: ST.tanpa, values: items.map((i) => n(i.tanpa_jadwal)) },
    { name: 'Belum dikerjakan', type: 'bar', color: ST.overdue, values: items.map((i) => n(i.overdue)) },
    { name: 'Belum waktunya', type: 'bar', color: ST.upcoming, values: items.map((i) => n(i.upcoming)) },
];

// rs: ringkasan { tepat, terlambat, lebih_awal, tanpa_jadwal, overdue, upcoming }
export const statusDonut = (rs) => [
    { label: 'Tepat waktu', value: n(rs.tepat), color: ST.tepat },
    { label: 'Terlambat', value: n(rs.terlambat), color: ST.telat },
    { label: 'Lebih awal', value: n(rs.lebih_awal), color: ST.awal },
    { label: 'Di luar jadwal', value: n(rs.tanpa_jadwal), color: ST.tanpa },
    { label: 'Belum dikerjakan', value: n(rs.overdue), color: ST.overdue },
    { label: 'Belum waktunya', value: n(rs.upcoming), color: ST.upcoming },
];

/* ------------------------------------------------------------------
| SEBARAN KETEPATAN
| Tepat | lebih awal | 1-3 hari | 4-7 | 8-14 | >14 | belum dikerjakan
| preg = { sebaran: [{key,label,jumlah}] } dari backend (JadwalMatcher::ringkasPergeseran)
| Dipakai sebagai rows untuk <HBars />
------------------------------------------------------------------ */
const WARNA_SEBARAN = {
    awal: '#6366f1',
    b1: '#fbbf24',
    b2: '#f59e0b',
    b3: '#f97316',
    b4: '#ea580c',
};

export const sebaranRows = (preg = {}, tepat = 0, overdue = 0) => {
    const rows = [
        { label: 'Tepat waktu', value: n(tepat), color: ST.tepat },
        ...(preg.sebaran ?? []).map((s) => ({
            label: s.label,
            value: n(s.jumlah),
            color: WARNA_SEBARAN[s.key] ?? ST.telat,
        })),
        { label: 'Belum dikerjakan', value: n(overdue), color: ST.overdue },
    ];

    return rows.map((r) => ({
        label: r.label,
        text: String(r.value),
        segments: [{ value: r.value, color: r.color, name: r.label }],
    }));
};

/* ------------------------------------------------------------------
| DAFTAR JADWAL BERGESER: Plan -> Act (+ alasan dari catatan)
| daftar: [{ item, divisi?, plan, act, plan_label?, act_label?, selisih, catatan }]
------------------------------------------------------------------ */
const tglPendek = (iso) =>
    iso
        ? new Date(`${iso}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' })
        : '-';

export const pasanganRows = (daftar = [], satuan = 'hari', merah = 14) =>
    daftar.map((p) => {
        const plan = p.plan_label ?? tglPendek(p.plan);
        const act = p.act_label ?? tglPendek(p.act);

        return {
            title: p.item || p.label || '-',
            sub: [p.divisi, `Plan ${plan} → Act ${act}`, p.catatan ? `Alasan: ${p.catatan}` : null]
                .filter(Boolean)
                .join(' · '),
            badge: `${p.selisih > 0 ? '+' : ''}${p.selisih} ${satuan}`,
            tone: p.selisih < 0 ? 'blue' : p.selisih > merah ? 'red' : 'amber',
        };
    });

/* ------------------------------------------------------------------
| DAFTAR (scroll di dalam panel)
| rows: [{ title, sub, badge, tone: 'red' | 'amber' | 'green' | 'blue' | 'slate' }]
------------------------------------------------------------------ */
const TONES = {
    red: 'bg-red-50 text-red-600 ring-red-200',
    amber: 'bg-amber-50 text-amber-700 ring-amber-200',
    green: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    blue: 'bg-blue-50 text-blue-700 ring-blue-200',
    slate: 'bg-slate-100 text-slate-600 ring-slate-200',
};

export function ListBox({ rows = [], empty = 'Tidak ada data', emptyTone = 'text-emerald-600' }) {
    if (!rows.length) {
        return (
            <div
                className={`flex h-full items-center justify-center px-4 text-center text-xs font-semibold ${emptyTone}`}
            >
                {empty}
            </div>
        );
    }

    return (
        <div className="dash-scroll h-full space-y-1.5 overflow-y-auto pr-1">
            {rows.map((r, i) => (
                <div
                    key={i}
                    style={r.color ? { borderLeft: `4px solid ${r.color}` } : undefined}
                    className="flex items-start justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50/70 px-2.5 py-1.5"
                >
                    <div className="min-w-0">
                        <p className="truncate text-[11.5px] font-bold text-slate-800" title={r.title}>
                            {r.title}
                        </p>
                        {r.sub && (
                            <p className="truncate text-[10.5px] text-slate-500" title={r.sub}>
                                {r.sub}
                            </p>
                        )}
                    </div>

                    {r.badge && (
                        <span
                            className={`shrink-0 rounded-md px-1.5 py-0.5 text-[10.5px] font-extrabold ring-1 ${
                                TONES[r.tone] ?? TONES.slate
                            }`}
                        >
                            {r.badge}
                        </span>
                    )}
                </div>
            ))}
        </div>
    );
}