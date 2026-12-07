import React from 'react';
import { C, Panel, Legend, XYChart, HBars, divColor, fmt } from './DashKit';
import { ST, STATUS_LEGEND, statusSeries, ListBox } from './DashList';

const tglPendek = (iso) =>
    new Date(`${iso}T00:00:00`).toLocaleDateString('id-ID', { day: 'numeric', month: 'short' });

// lengkapi 'selesai' & 'jatuh_tempo' kalau belum ada (data bulanan tidak membawanya)
const lengkap = (d) => {
    const selesai =
        d.selesai ?? Number(d.tepat || 0) + Number(d.terlambat || 0) + Number(d.lebih_awal || 0);
    const jatuh = d.jatuh_tempo ?? Math.max(Number(d.jadwal || 0) - Number(d.upcoming || 0), 0);

    return { ...d, selesai, jatuh_tempo: jatuh };
};

// Capaian per divisi: selesai (warna divisi), belum dikerjakan (merah), belum waktunya (abu)
const capaianRows = (list = []) =>
    list.map((raw, i) => {
        const d = lengkap(raw);
        const pct = d.jatuh_tempo > 0 ? (d.selesai / d.jatuh_tempo) * 100 : null;

        return {
            label: d.divisi,
            text: pct === null ? '-' : `${fmt(pct, 0)}%`,
            segments: [
                { value: Number(d.selesai || 0), color: divColor(d.divisi, i), name: 'Selesai' },
                { value: Number(d.overdue || 0), color: ST.overdue, name: 'Belum dikerjakan' },
                { value: Number(d.upcoming || 0), color: ST.upcoming, name: 'Belum waktunya' },
            ],
        };
    });

const CAPAIAN_LEGEND = [
    { label: 'Selesai (warna divisi)', color: '#2563eb' },
    { label: 'Belum dikerjakan', color: ST.overdue },
    { label: 'Belum waktunya', color: ST.upcoming },
];

/* ------------------------------------------------------------------
| PREVENTIVE - PERIODE (2 grafik)
| ACT per divisi vs Plan | Capaian per divisi
------------------------------------------------------------------ */
export function AnnualDashboard({ report, stackDivisi = [], divisiStat = [], animated }) {
    const spansYears = report.some((i) => i.tahun !== report[0].tahun);

    const cats = report.map((i) => ({
        label: String(i.nama_bulan || '').slice(0, 3),
        sub: spansYears ? String(i.tahun) : '',
    }));

    const series = [
        ...stackDivisi.map((d, i) => ({
            name: d,
            type: 'bar',
            color: divColor(d, i),
            values: report.map((r) => Number(r.act_per_divisi?.[d] || 0)),
        })),
        {
            name: 'Plan (jadwal)',
            type: 'line',
            color: C.magenta,
            values: report.map((r) => Number(r.plan || 0)),
        },
    ];

    return (
        <div className="grid h-full min-h-0 grid-cols-1 gap-3 xl:grid-cols-12 xl:grid-rows-1">
            <Panel
                title="Pekerjaan Selesai (ACT) vs Jadwal (Plan) per Bulan"
                className="min-h-[300px] xl:col-span-8"
                right={
                    <Legend
                        items={[
                            ...stackDivisi.map((d, i) => ({ label: d, color: divColor(d, i) })),
                            { label: 'Plan (jadwal)', color: C.magenta, line: true },
                        ]}
                    />
                }
            >
                <XYChart cats={cats} series={series} stack labels="totals" animated={animated} />
            </Panel>

            <Panel
                title="Capaian per Divisi"
                className="min-h-[300px] xl:col-span-4"
                right={<Legend items={CAPAIAN_LEGEND} />}
            >
                <HBars rows={capaianRows(divisiStat)} animated={animated} />
            </Panel>
        </div>
    );
}

/* ------------------------------------------------------------------
| PREVENTIVE - BULANAN (3 panel)
| Progres target vs realisasi | status per divisi | perlu ditindaklanjuti
------------------------------------------------------------------ */
export function MonthlyDashboard({ divisiReport, progres = [], terlambat = [], animated }) {
    const cats = progres.map((p) => ({ label: String(p.hari) }));

    const lineSeries = [
        { name: 'Target (jadwal)', type: 'line', color: C.magenta, values: progres.map((p) => p.plan) },
        {
            name: 'Realisasi (ACT)',
            type: 'line',
            color: C.green,
            area: true,
            values: progres.map((p) => p.act),
        },
    ];

    const listRows = terlambat.map((t) => ({
        title: t.item || '-',
        sub: `${t.divisi} · jadwal ${tglPendek(t.tanggal)}`,
        badge: `${t.hari} hari`,
        tone: t.hari > 7 ? 'red' : 'amber',
        color: divColor(t.divisi),
    }));

    return (
        <div className="grid h-full min-h-0 grid-cols-1 gap-3 xl:grid-cols-12 xl:grid-rows-2">
            <Panel
                title="Progres Bulan Ini: Target vs Realisasi"
                className="min-h-[260px] xl:col-span-7"
                right={
                    <Legend
                        items={[
                            { label: 'Target (jadwal)', color: C.magenta, line: true },
                            { label: 'Realisasi (ACT)', color: C.green, line: true },
                        ]}
                    />
                }
            >
                <XYChart cats={cats} series={lineSeries} animated={animated} />
            </Panel>

            <Panel
                title="Status per Divisi"
                className="min-h-[260px] xl:col-span-5"
                right={<Legend items={STATUS_LEGEND} />}
            >
                <XYChart
                    cats={divisiReport.map((d) => ({ label: d.divisi }))}
                    series={statusSeries(divisiReport)}
                    stack
                    labels="totals"
                    maxBar={48}
                    animated={animated}
                />
            </Panel>

            <Panel
                title={`Perlu Ditindaklanjuti${terlambat.length ? ` (${terlambat.length})` : ''}`}
                className="min-h-[200px] xl:col-span-12"
            >
                <ListBox rows={listRows} empty="Tidak ada jadwal yang terlewat pada bulan ini" />
            </Panel>
        </div>
    );
}