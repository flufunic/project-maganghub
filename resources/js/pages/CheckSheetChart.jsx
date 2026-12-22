import React from 'react';
import { Panel, Legend, XYChart, divColor } from './DashKit';
import { ListBox } from './DashList';

const OPEN = '#ef4444';
const CLOSED = '#10b981';

const potong = (s, n = 80) => (s && s.length > n ? `${s.slice(0, n)}...` : s || '-');

/* ------------------------------------------------------------------
| CHECK SHEET: 1 SLIDE (4 panel)
| Atas : mesin sudah diisi per bulan (per divisi) | abnormality per bulan
| Bawah: belum dicek hari ini | abnormality belum selesai
------------------------------------------------------------------ */
export function CheckSheetRingkas({ divisi = [], laporan = [], rutin = {}, terbuka = [], animated }) {
    const cats = laporan.map((m) => ({ label: String(m.nama_bulan || '').slice(0, 3) }));

    const rutinSeries = divisi.map((d, i) => ({
        name: d,
        type: 'bar',
        color: divColor(d, i),
        values: laporan.map((m) => m.persen?.[d] ?? null),
    }));

    const abnSeries = [
        {
            name: 'Selesai',
            type: 'bar',
            color: CLOSED,
            values: laporan.map((m) => Number(m.abn_selesai || 0)),
        },
        {
            name: 'Belum selesai',
            type: 'bar',
            color: OPEN,
            values: laporan.map((m) => Number(m.abn_terbuka || 0)),
        },
    ];

    const belumRows = (rutin.belum_hari_ini ?? []).map((b) => ({
        title: `${b.mesin} · ${b.checksheet}`,
        sub: b.divisi,
        badge: `${b.sisa}/${b.total}`,
        tone: b.sisa === b.total ? 'red' : 'amber',
    }));

    const abnRows = (terbuka ?? []).map((a) => ({
        title: potong(a.abnormality),
        sub: [a.divisi, a.mesin, a.pic ? `PIC ${a.pic}` : null].filter(Boolean).join(' · '),
        badge: `${a.umur} hari`,
        tone: a.umur > 14 ? 'red' : a.umur > 7 ? 'amber' : 'slate',
    }));

    return (
        <div className="grid h-full min-h-0 grid-cols-1 gap-3 xl:grid-cols-12 xl:grid-rows-2">
            <Panel
                title="Mesin Sudah Diisi per Bulan (%)"
                className="min-h-[260px] xl:col-span-7"
                right={<Legend items={divisi.map((d, i) => ({ label: d, color: divColor(d, i) }))} />}
            >
                <XYChart cats={cats} series={rutinSeries} maxY={100} suffix="%" animated={animated} />
            </Panel>

            <Panel
                title="Abnormality per Bulan"
                className="min-h-[260px] xl:col-span-5"
                right={
                    <Legend
                        items={[
                            { label: 'Selesai', color: CLOSED },
                            { label: 'Belum selesai', color: OPEN },
                        ]}
                    />
                }
            >
                <XYChart cats={cats} series={abnSeries} stack labels="totals" animated={animated} />
                
            </Panel>

            <Panel
                title={`Belum Dicek Hari Ini${belumRows.length ? ` (${belumRows.length})` : ''}`}
                className="min-h-[200px] xl:col-span-6"
            >
                <div className="h-full max-h-[320px] overflow-y-auto pr-1">
                    <ListBox
                        rows={belumRows}
                        empty={
                            rutin.hari_ini_kerja === false
                                ? 'Belum ada pengecekan hari ini (atau hari libur)'
                                : 'Semua mesin sudah dicek hari ini'
                        }
                    />
                </div>
            </Panel>

            <Panel
                title={`Abnormality Belum Selesai${abnRows.length ? ` (${abnRows.length})` : ''}`}
                className="min-h-[200px] xl:col-span-6"
            >
                <ListBox rows={abnRows} empty="Semua abnormality sudah selesai" />
            </Panel>
        </div>
    );
}

// kompatibilitas: nama lama
export const CheckSheetDashboard = CheckSheetRingkas;