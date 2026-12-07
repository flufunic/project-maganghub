import React, { useState } from 'react';
import { C, Panel, GaugeChart, ChartBox, TipBox } from './DashKit';

export const MONTHS_SHORT = [
    'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun',
    'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des',
];

const WARNA = {
    tepat: '#10b981',
    geser: '#f59e0b',
    terlewat: '#fb7185',
    mendatang: '#cbd5e1',
    luar: '#818cf8',
};

// urutan tumpukan dari bawah ke atas
const SEGMEN = [
    { key: 'tepat', label: 'Selesai tepat jadwal', color: WARNA.tepat },
    { key: 'geser', label: 'Selesai, bergeser', color: WARNA.geser },
    { key: 'terlewat', label: 'Belum terlaksana', color: WARNA.terlewat },
    { key: 'mendatang', label: 'Belum waktunya', color: WARNA.mendatang },
    { key: 'luar', label: 'Tambahan', color: WARNA.luar },
];

const RS_KOSONG = {
    jadwal: 0,
    jatuh_tempo: 0,
    selesai: 0,
    tepat: 0,
    terlambat: 0,
    lebih_awal: 0,
    tanpa_jadwal: 0,
    overdue: 0,
    upcoming: 0,
    persen_selesai: 0,
    persen_tepat: 0,
    persen_tahun: 0,
};

function niceScale(maxValue, ticks = 4) {
    if (maxValue <= 0) return { max: ticks, step: 1 };

    const rawStep = maxValue / ticks;
    const magnitude = Math.pow(10, Math.floor(Math.log10(rawStep)));
    const residual = rawStep / magnitude;

    let niceStep;
    if (residual <= 1) niceStep = 1;
    else if (residual <= 2) niceStep = 2;
    else if (residual <= 5) niceStep = 5;
    else niceStep = 10;

    const step = Math.max(1, niceStep * magnitude);

    return { max: Math.ceil(maxValue / step) * step, step };
}

const statusText = (pct) =>
    pct >= 100 ? 'Target tercapai' : pct >= 75 ? 'Hampir tercapai' : 'Sedang berjalan';

function Dot({ color }) {
    return <span className="inline-block h-2.5 w-2.5 shrink-0 rounded-sm" style={{ background: color }} />;
}

function LegendRow() {
    return (
        <div className="flex flex-wrap items-center justify-end gap-x-3 gap-y-1">
            {SEGMEN.map((s) => (
                <span
                    key={s.key}
                    className="inline-flex items-center gap-1 text-[10px] font-semibold text-slate-600"
                >
                    <Dot color={s.color} />
                    {s.label}
                </span>
            ))}
        </div>
    );
}

function Empty({ text }) {
    return (
        <div className="flex h-full min-h-[80px] items-center justify-center px-3 text-center text-xs font-semibold text-slate-400">
            {text}
        </div>
    );
}

/* ------------------------------------------------------------------
| GRAFIK BULANAN (batang bertumpuk)
------------------------------------------------------------------ */
function MonthChart({ data, animated }) {
    const [hover, setHover] = useState(null);

    const totals = data.map((d) => SEGMEN.reduce((s, g) => s + Number(d[g.key] || 0), 0));
    const maxValue = Math.max(0, ...totals);

    return (
        <ChartBox>
            {({ w, h, show, hide }) => {
                const m = { l: 34, r: 10, t: 20, b: 26 };
                const iw = Math.max(10, w - m.l - m.r);
                const ih = Math.max(10, h - m.t - m.b);
                const { max: yMax, step } = niceScale(maxValue);

                const slot = iw / Math.max(1, data.length);
                const barW = Math.min(40, slot * 0.6);
                const cx = (i) => m.l + slot * (i + 0.5);
                const y = (v) => m.t + ih - (v / yMax) * ih;

                const grid = [];
                for (let v = 0; v <= yMax; v += step) grid.push(v);

                const tipFor = (i) => {
                    const d = data[i];

                    return (
                        <TipBox
                            title={d.nama_bulan}
                            rows={[
                                ...SEGMEN.map((g) => ({
                                    color: g.color,
                                    label: g.label,
                                    value: Number(d[g.key] || 0),
                                })).filter((r) => r.value > 0),
                                { label: 'Total jadwal', value: totals[i], strong: true },
                            ]}
                        />
                    );
                };

                return (
                    <svg width={w} height={h} className="block overflow-visible">
                        {grid.map((v) => (
                            <g key={v}>
                                <line
                                    x1={m.l}
                                    x2={w - m.r}
                                    y1={y(v)}
                                    y2={y(v)}
                                    stroke={v === 0 ? '#cbd5e1' : '#e2e8f0'}
                                    strokeDasharray={v === 0 ? undefined : '4 5'}
                                />
                                <text
                                    x={m.l - 8}
                                    y={y(v) + 3.5}
                                    textAnchor="end"
                                    fontSize="10"
                                    fontWeight="600"
                                    fill="#64748b"
                                >
                                    {v}
                                </text>
                            </g>
                        ))}

                        {hover !== null && (
                            <rect
                                x={cx(hover) - slot / 2 + 2}
                                y={m.t - 6}
                                width={Math.max(slot - 4, 4)}
                                height={ih + 6}
                                rx="8"
                                fill="rgba(37,99,235,.08)"
                            />
                        )}

                        {data.map((d, i) => {
                            let acc = 0;

                            return (
                                <g
                                    key={d.bulan ?? i}
                                    style={{
                                        transformBox: 'fill-box',
                                        transformOrigin: '50% 100%',
                                        transform: animated ? 'scaleY(1)' : 'scaleY(0)',
                                        transition: `transform 900ms cubic-bezier(.34,1.3,.64,1) ${i * 45}ms`,
                                    }}
                                >
                                    {SEGMEN.map((g) => {
                                        const v = Number(d[g.key] || 0);
                                        if (v <= 0) return null;

                                        const y1 = y(acc + v);
                                        const hh = Math.max(y(acc) - y1, 0);
                                        acc += v;

                                        return (
                                            <rect
                                                key={g.key}
                                                x={cx(i) - barW / 2}
                                                y={y1}
                                                width={barW}
                                                height={hh}
                                                rx="3"
                                                fill={g.color}
                                                stroke="rgba(255,255,255,.85)"
                                                strokeWidth="1"
                                            />
                                        );
                                    })}
                                </g>
                            );
                        })}

                        {data.map((_, i) =>
                            totals[i] > 0 ? (
                                <text
                                    key={`t${i}`}
                                    x={cx(i)}
                                    y={y(totals[i]) - 6}
                                    textAnchor="middle"
                                    fontSize="10.5"
                                    fontWeight="800"
                                    fill="#1e293b"
                                    style={{
                                        opacity: animated ? 1 : 0,
                                        transition: `opacity 500ms ${600 + i * 45}ms`,
                                    }}
                                >
                                    {totals[i]}
                                </text>
                            ) : null
                        )}

                        {data.map((_, i) => (
                            <text
                                key={`m${i}`}
                                x={cx(i)}
                                y={m.t + ih + 16}
                                textAnchor="middle"
                                fontSize={slot < 30 ? 9 : 10.5}
                                fontWeight="700"
                                fill={hover === i ? C.cyan : '#475569'}
                            >
                                {MONTHS_SHORT[i]}
                            </text>
                        ))}

                        {maxValue === 0 && (
                            <text
                                x={w / 2}
                                y={h / 2}
                                textAnchor="middle"
                                fontSize="12"
                                fontWeight="600"
                                fill="#94a3b8"
                            >
                                Belum ada jadwal overhaul pada tahun ini
                            </text>
                        )}

                        {data.map((_, i) => (
                            <rect
                                key={`h${i}`}
                                x={cx(i) - slot / 2}
                                y={m.t - 6}
                                width={slot}
                                height={ih + 6}
                                fill="transparent"
                                onMouseMove={(e) => {
                                    setHover(i);
                                    show(e, tipFor(i));
                                }}
                                onMouseLeave={() => {
                                    setHover(null);
                                    hide();
                                }}
                            />
                        ))}
                    </svg>
                );
            }}
        </ChartBox>
    );
}

/* Kalimat ringkas: inti pesan dalam satu baca */
function Insight({ r, pg }) {
    if (!r.jadwal) {
        return <p className="text-xs font-semibold text-slate-500">Belum ada jadwal overhaul pada tahun ini.</p>;
    }

    const geser = (r.terlambat ?? 0) + (r.lebih_awal ?? 0);

    return (
        <p className="text-[12px] font-medium leading-relaxed text-slate-600">
            Dari <b className="text-slate-900">{r.jatuh_tempo}</b> jadwal yang sudah jatuh tempo,{' '}
            <b className="text-emerald-600">{r.selesai}</b> sudah terlaksana
            {geser > 0 && (
                <>
                    {' '}
                    (<b className="text-amber-600">{geser}</b> bergeser
                    {pg?.maks > 0 ? `, paling jauh +${pg.maks} minggu` : ''})
                </>
            )}
            {r.overdue > 0 && (
                <>
                    {'. '}
                    <b className="text-rose-500">{r.overdue}</b> perlu dijadwalkan ulang
                </>
            )}
            {r.upcoming > 0 && <>{'. '}{r.upcoming} lagi belum waktunya</>}.
        </p>
    );
}

/* Panel pencapaian: gauge + rincian */
function StatusBody({ r, animated }) {
    const geser = (r.terlambat ?? 0) + (r.lebih_awal ?? 0);

    const rows = [
        { label: 'Tepat jadwal', value: r.tepat, color: WARNA.tepat },
        { label: 'Selesai, bergeser', value: geser, color: WARNA.geser },
        { label: 'Belum terlaksana', value: r.overdue, color: WARNA.terlewat },
        { label: 'Belum waktunya', value: r.upcoming, color: WARNA.mendatang },
    ];

    return (
        <div className="flex h-full min-h-0 flex-col">
            <div className="min-h-0 flex-1">
                <GaugeChart
                    pct={r.persen_selesai ?? 0}
                    color={C.green}
                    animated={animated}
                    label="Pencapaian jadwal jatuh tempo"
                />
            </div>

            <p className="mt-1 text-center text-[11px] font-bold text-slate-500">
                {r.jatuh_tempo > 0 ? statusText(r.persen_selesai ?? 0) : 'Belum ada jadwal jatuh tempo'}
            </p>

            <ul className="mt-2 grid shrink-0 grid-cols-2 gap-x-4 gap-y-1.5">
                {rows.map((x) => (
                    <li key={x.label} className="flex items-center justify-between gap-2 text-[11px]">
                        <span className="inline-flex items-center gap-1.5 font-semibold text-slate-600">
                            <Dot color={x.color} />
                            {x.label}
                        </span>
                        <span className="font-extrabold tabular-nums text-slate-900">{x.value ?? 0}</span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/* Panel kendala & tindak lanjut */
function PerhatianBody({ perhatian }) {
    if (perhatian.length === 0) return <Empty text="Semua jadwal berjalan sesuai rencana" />;

    return (
        <ul className="dash-scroll h-full min-h-0 space-y-1.5 overflow-y-auto pr-1">
            {perhatian.map((p, i) => {
                const terlewat = p.status === 'terlewat';
                const awal = p.status === 'bergeser' && p.selisih < 0;

                const badge = terlewat
                    ? { text: 'Perlu dijadwalkan ulang', cls: 'bg-rose-50 text-rose-600' }
                    : awal
                    ? { text: `Lebih awal ${Math.abs(p.selisih)} mgg`, cls: 'bg-emerald-50 text-emerald-600' }
                    : { text: `Bergeser +${p.selisih} mgg`, cls: 'bg-amber-50 text-amber-700' };

                return (
                    <li
                        key={`${p.mesin}-${p.nama}-${i}`}
                        className="rounded-lg border border-slate-200 bg-white px-2.5 py-1.5"
                    >
                        <div className="flex items-start justify-between gap-2">
                            <p className="min-w-0 truncate text-[11px] font-extrabold text-slate-800">
                                {p.mesin}
                                {p.nama ? <span className="font-semibold text-slate-500"> / {p.nama}</span> : null}
                            </p>
                            <span className={`shrink-0 rounded-full px-2 py-0.5 text-[9px] font-bold ${badge.cls}`}>
                                {badge.text}
                            </span>
                        </div>

                        <p className="mt-0.5 text-[10px] font-semibold text-slate-500">
                            Rencana {p.rencana}
                            {p.aktual ? ` → Aktual ${p.aktual}` : ''}
                            {p.catatan ? <span className="italic text-slate-600"> · Kendala: {p.catatan}</span> : null}
                        </p>
                    </li>
                );
            })}
        </ul>
    );
}

/* Panel progres per mesin */
function MesinBody({ perMesin }) {
    if (perMesin.length === 0) return <Empty text="Belum ada data mesin" />;

    return (
        <ul className="dash-scroll h-full min-h-0 space-y-2 overflow-y-auto pr-1">
            {perMesin.map((m) => {
                const total = Math.max(m.jadwal, 1);

                return (
                    <li key={m.mesin}>
                        <div className="flex items-center justify-between gap-2">
                            <p className="min-w-0 truncate text-[11px] font-extrabold text-slate-800">{m.mesin}</p>
                            <span className="shrink-0 text-[11px] font-extrabold tabular-nums text-slate-700">
                                {m.selesai}/{m.jadwal}
                            </span>
                        </div>

                        <div className="mt-1 flex h-2 overflow-hidden rounded-full bg-slate-100">
                            <span style={{ width: `${(m.tepat / total) * 100}%`, background: WARNA.tepat }} />
                            <span style={{ width: `${(m.bergeser / total) * 100}%`, background: WARNA.geser }} />
                            <span style={{ width: `${(m.terlewat / total) * 100}%`, background: WARNA.terlewat }} />
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}

/* ------------------------------------------------------------------
| DASHBOARD OVERHAUL (4 panel)
------------------------------------------------------------------ */
export function OverhaulDashboard({
    data = [],
    ringkasan = RS_KOSONG,
    perhatian = [],
    pergeseran = {},
    perMesin = [],
    animated,
}) {
    const r = { ...RS_KOSONG, ...ringkasan };

    return (
        <div className="grid h-full min-h-0 grid-cols-1 gap-3 xl:grid-cols-12 xl:grid-rows-2">
            <Panel
                title="Rencana vs Pelaksanaan per Bulan"
                className="min-h-[300px] xl:col-span-8"
                right={<LegendRow />}
            >
                <div className="flex h-full min-h-0 flex-col gap-1">
                    <div className="shrink-0">
                        <Insight r={r} pg={pergeseran} />
                    </div>
                    <div className="min-h-0 flex-1">
                        <MonthChart data={data} animated={animated} />
                    </div>
                </div>
            </Panel>

            <Panel title="Pencapaian" className="min-h-[300px] xl:col-span-4">
                <StatusBody r={r} animated={animated} />
            </Panel>

            <Panel title="Kendala & Tindak Lanjut" className="min-h-[240px] xl:col-span-7">
                <PerhatianBody perhatian={perhatian} />
            </Panel>

            <Panel title="Progres per Mesin" className="min-h-[240px] xl:col-span-5">
                <MesinBody perMesin={perMesin} />
            </Panel>
        </div>
    );
}