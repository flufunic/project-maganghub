/* ------------------------------------------------------------------
| EXPORT PDF LAPORAN MAINTENANCE (1 PDF, ada grafik, tampilan rapi)
| Tanpa library: membangun HTML khusus cetak di iframe tersembunyi,
| lalu print() -> pilih "Simpan sebagai PDF".
|
| Isi: Preventive Periode -> Preventive Bulanan -> Check Sheet -> Overhaul
------------------------------------------------------------------ */

const esc = (value) =>
    String(value ?? '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');

const n = (v) => Number(v || 0);
const pct = (a, b) => (n(b) > 0 ? `${((n(a) / n(b)) * 100).toFixed(1)}%` : '-');
const show = (v, suf = '') => (v === null || v === undefined ? '-' : `${v}${suf}`);

/* ---------- warna divisi (dari database, lewat prop warnaDivisi) ---------- */
let PETA_WARNA = {};

const warnaTeks = (hex) => {
    const m = /^#?([0-9a-f]{6})$/i.exec(String(hex));

    if (!m) return '#ffffff';

    const x = parseInt(m[1], 16);
    const lum = (((x >> 16) & 255) * 299 + ((x >> 8) & 255) * 587 + (x & 255) * 114) / 1000;

    return lum > 150 ? '#0f172a' : '#ffffff';
};

const warnaDivisi = (d) => PETA_WARNA[d] ?? '#94a3b8';

const labelPeriode = (annualReport) => {
    const a = annualReport[0];
    const z = annualReport[annualReport.length - 1];

    if (!a) return '-';

    return a.bulan === z.bulan && a.tahun === z.tahun
        ? `${a.nama_bulan} ${a.tahun}`
        : `${a.nama_bulan} ${a.tahun} - ${z.nama_bulan} ${z.tahun}`;
};

/* ------------------------------------------------------------------
| STYLE
------------------------------------------------------------------ */
const STYLE = `
    @page {
        size: A4 portrait;
        margin: 14mm;
        @bottom-right { content: "Hal. " counter(page); font: 9px Arial, sans-serif; color: #94a3b8; }
    }
    * { box-sizing: border-box; }
    html, body { margin: 0; padding: 0; }
    body {
        font-family: 'Segoe UI', Roboto, Arial, sans-serif;
        color: #0f172a; font-size: 11px; line-height: 1.45;
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    header { border-bottom: 3px solid #1447b8; padding-bottom: 8px; margin-bottom: 12px; }
    header h1 { margin: 0; font-size: 20px; }
    header p { margin: 2px 0 0; color: #64748b; font-size: 10px; }

    h2.bagian { font-size: 15px; margin: 0 0 10px; padding: 6px 10px; background: #eff6ff; border-left: 5px solid #1447b8; color: #1e3a8a; break-after: avoid; page-break-after: avoid; }
    h3 { font-size: 12px; margin: 0 0 6px; break-after: avoid; page-break-after: avoid; }
    p { margin: 0 0 8px; color: #334155; }
    .page-break { break-before: page; page-break-before: always; }
    .card { border: 1px solid #e2e8f0; border-radius: 10px; padding: 10px 12px; margin-bottom: 12px; break-inside: avoid; page-break-inside: avoid; }
    .empty { text-align: center; color: #64748b; padding: 18px 0; }
    .note { font-size: 9.5px; color: #64748b; margin: 2px 0 8px; }

    .kpi-row { display: flex; gap: 8px; margin-bottom: 12px; }
    .kpi { flex: 1; border: 1px solid #e2e8f0; border-radius: 8px; padding: 7px 10px; break-inside: avoid; }
    .kpi small { display: block; color: #64748b; font-size: 9px; }
    .kpi b { font-size: 16px; }

    /* GRAFIK */
    .chart { padding-left: 34px; }
    .plot { position: relative; height: 170px; margin-bottom: 28px; border-bottom: 1px solid #94a3b8; }
    .grid-line { position: absolute; left: 0; right: 0; border-top: 1px dashed #cbd5e1; }
    .y-label { position: absolute; left: -34px; width: 28px; text-align: right; transform: translateY(50%); font-size: 9px; color: #64748b; }
    .groups { position: absolute; inset: 0; display: flex; }
    .group { flex: 1; position: relative; }
    .group-bars { position: absolute; inset: 0; display: flex; justify-content: center; align-items: flex-end; gap: 3px; }
    .bar-wrap { position: relative; height: 100%; }
    .bar { position: absolute; bottom: 0; left: 0; right: 0; border-radius: 4px 4px 0 0; }
    .bar-value { position: absolute; left: 50%; transform: translateX(-50%); font-weight: 800; font-size: 9px; white-space: nowrap; }
    .group-label { position: absolute; top: calc(100% + 6px); left: 0; right: 0; text-align: center; font-weight: 700; font-size: 10px; color: #475569; }
    .group-label small { display: block; font-weight: 600; color: #94a3b8; font-size: 8px; }
    .legend { display: flex; flex-wrap: wrap; justify-content: center; gap: 4px 16px; font-weight: 600; color: #475569; font-size: 10px; }
    .legend span { display: inline-flex; align-items: center; }
    .sq { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 5px; }
    .line-key { display: inline-block; width: 18px; border-top: 3px solid #f97316; margin-right: 5px; }
    .stack { position: absolute; bottom: 0; left: 50%; transform: translateX(-50%); width: 70%; max-width: 38px; display: flex; flex-direction: column-reverse; border-radius: 5px 5px 0 0; overflow: hidden; }
    .seg { flex-basis: 0; min-height: 0; display: flex; align-items: center; justify-content: center; font-size: 9px; font-weight: 800; line-height: 1; border-top: 1px solid rgba(255,255,255,.5); overflow: hidden; }
    .seg:first-child { border-top: 0; }
    .stack-total { position: absolute; left: 50%; transform: translateX(-50%); font-size: 10px; font-weight: 800; color: #334155; white-space: nowrap; }
    .plan-layer { position: absolute; inset: 0; pointer-events: none; }
    .plan-layer svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; }
    .plan-dot { position: absolute; width: 8px; height: 8px; border-radius: 50%; background: #fff; border: 2.5px solid #f97316; transform: translate(-50%, -50%); }
    .plan-label { position: absolute; transform: translate(-50%, -20px); font-size: 9px; font-weight: 800; color: #ea580c; background: #fff; border-radius: 4px; padding: 0 3px; }

    /* TABEL */
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    thead { display: table-header-group; }
    tr { break-inside: avoid; page-break-inside: avoid; }
    th { background: #f1f5f9; color: #475569; font-size: 10px; text-align: left; padding: 6px 7px; border-bottom: 1px solid #cbd5e1; }
    td { padding: 5px 7px; border-bottom: 1px solid #e2e8f0; vertical-align: top; font-size: 10.5px; }
    tbody tr:nth-child(even) td { background: #f8fafc; }
    tfoot td { background: #f1f5f9; border-top: 2px solid #cbd5e1; font-weight: 700; }
    .c { text-align: center; }
    .muted { color: #94a3b8; }
    .blue { color: #2563eb; font-weight: 700; }
    .amber { color: #d97706; font-weight: 700; }
    .ok { color: #16a34a; font-weight: 700; }
    .red { color: #dc2626; font-weight: 700; }
`;

/* ------------------------------------------------------------------
| KOMPONEN KECIL
------------------------------------------------------------------ */
const kosong = (t) => `<p class="empty">${esc(t)}</p>`;

const kpiRow = (items) =>
    `<div class="kpi-row">${items
        .map(
            ([label, value, color]) =>
                `<div class="kpi"><small>${esc(label)}</small><b style="color:${color || '#0f172a'}">${esc(value)}</b></div>`
        )
        .join('')}</div>`;

const tabel = ({ head, rows, foot, kiri = [] }) => {
    const td = (v, i) => `<td class="${kiri.includes(i) ? '' : 'c'}">${v}</td>`;

    return `
    <table>
        <thead><tr>${head.map((h, i) => `<th class="${kiri.includes(i) ? '' : 'c'}">${h}</th>`).join('')}</tr></thead>
        <tbody>${rows.map((r) => `<tr>${r.map(td).join('')}</tr>`).join('')}</tbody>
        ${foot ? `<tfoot><tr>${foot.map(td).join('')}</tr></tfoot>` : ''}
    </table>`;
};

const ticksHtml = (max) =>
    [0, 1, 2, 3, 4]
        .map((i) => {
            const v = Math.round(((max * i) / 4) * 10) / 10;

            return `<div class="grid-line" style="bottom:${i * 25}%"></div><span class="y-label" style="bottom:${i * 25}%">${v}</span>`;
        })
        .join('');

/* ------------------------------------------------------------------
| GRAFIK
------------------------------------------------------------------ */

/* Batang berkelompok: cats ['Jan',...], series [{name,color,values}] */
const grafikKelompok = ({ cats, series, suffix = '' }) => {
    const max = Math.max(1, ...series.flatMap((s) => s.values.map((v) => n(v))));
    const barW = Math.max(7, Math.floor(44 / Math.max(series.length, 1)));

    const groups = cats
        .map((c, i) => {
            const bars = series
                .map((s) => {
                    const v = n(s.values[i]);
                    const h = v > 0 ? Math.max((v / max) * 100, 3) : 0;

                    return `<div class="bar-wrap" style="width:${barW}px">
                        ${v > 0 ? `<span class="bar-value" style="bottom:calc(${h}% + 2px);color:${s.color}">${v}${suffix}</span>` : ''}
                        <div class="bar" style="height:${h}%;background:${s.color}"></div>
                    </div>`;
                })
                .join('');

            return `<div class="group"><div class="group-bars">${bars}</div><div class="group-label">${esc(c)}</div></div>`;
        })
        .join('');

    const legend = series
        .map((s) => `<span><i class="sq" style="background:${s.color}"></i>${esc(s.name)}</span>`)
        .join('');

    return `<div class="chart"><div class="plot">${ticksHtml(max)}<div class="groups">${groups}</div></div></div>
            <div class="legend">${legend}</div>`;
};

/* Batang bertumpuk. segmen: [{key,label,color}] ; data: array objek */
const grafikTumpuk = ({ data, segmen, label }) => {
    const totals = data.map((d) => segmen.reduce((s, g) => s + n(d[g.key]), 0));
    const max = Math.max(1, ...totals);

    const groups = data
        .map((d, i) => {
            const h = totals[i] > 0 ? Math.max((totals[i] / max) * 100, 3) : 0;
            const segs = segmen
                .filter((g) => n(d[g.key]) > 0)
                .map(
                    (g) =>
                        `<div class="seg" style="flex-grow:${n(d[g.key])};background:${g.color};color:${warnaTeks(g.color)}">${n(d[g.key])}</div>`
                )
                .join('');

            return `<div class="group">
                ${totals[i] > 0 ? `<div class="stack" style="height:${h}%">${segs}</div><span class="stack-total" style="bottom:calc(${h}% + 3px)">${totals[i]}</span>` : ''}
                <div class="group-label">${esc(label(d))}</div>
            </div>`;
        })
        .join('');

    const legend = segmen
        .map((g) => `<span><i class="sq" style="background:${g.color}"></i>${esc(g.label)}</span>`)
        .join('');

    return `<div class="chart"><div class="plot">${ticksHtml(max)}<div class="groups">${groups}</div></div></div>
            <div class="legend">${legend}</div>`;
};

/* Periode: ACT bertumpuk per divisi + garis Plan */
const grafikPeriode = (annualReport, stackDivisi) => {
    const max = Math.max(1, ...annualReport.flatMap((r) => [n(r.act), n(r.plan)]));
    const total = annualReport.length;
    const lintasTahun = annualReport.some((r) => r.tahun !== annualReport[0].tahun);

    const groups = annualReport
        .map((r) => {
            const act = n(r.act);
            const h = act > 0 ? Math.max((act / max) * 100, 3) : 0;
            const segs = stackDivisi
                .map((d) => ({ d, v: n(r.act_per_divisi?.[d]), c: warnaDivisi(d) }))
                .filter((s) => s.v > 0);

            return `<div class="group">
                ${act > 0 ? `<div class="stack" style="height:${h}%">${segs.map((s) => `<div class="seg" style="flex-grow:${s.v};background:${s.c};color:${warnaTeks(s.c)}">${s.v}</div>`).join('')}</div>` : ''}
                ${segs.length > 1 && act > 0 ? `<span class="stack-total" style="bottom:calc(${h}% + 3px)">${act}</span>` : ''}
                <div class="group-label">${esc(String(r.nama_bulan).slice(0, 3))}${lintasTahun ? `<small>${esc(r.tahun)}</small>` : ''}</div>
            </div>`;
        })
        .join('');

    const pts = annualReport.map((r, i) => ({
        x: total === 1 ? 50 : ((i + 0.5) / total) * 100,
        y: 100 - (n(r.plan) / max) * 100,
        v: n(r.plan),
    }));

    const legend =
        stackDivisi.map((d) => `<span><i class="sq" style="background:${warnaDivisi(d)}"></i>${esc(d)}</span>`).join('') +
        `<span><i class="line-key"></i>Plan (jadwal)</span>`;

    return `<div class="chart"><div class="plot">${ticksHtml(max)}
        <div class="groups">${groups}</div>
        <div class="plan-layer">
            <svg viewBox="0 0 100 100" preserveAspectRatio="none">
                <polyline points="${pts.map((p) => `${p.x},${p.y}`).join(' ')}" fill="none" stroke="#f97316" stroke-width="2.5" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            ${pts.map((p) => `<span class="plan-dot" style="left:${p.x}%;top:${p.y}%"></span>${p.v > 0 ? `<span class="plan-label" style="left:${p.x}%;top:${p.y}%">${p.v}</span>` : ''}`).join('')}
        </div>
    </div></div><div class="legend">${legend}</div>`;
};

/* ------------------------------------------------------------------
| BAGIAN-BAGIAN
------------------------------------------------------------------ */
const bagianPeriode = ({ annualReport, daftarDivisi }) => {
    if (!annualReport.length) {
        return `<h2 class="bagian">Preventive Maintenance - Periode</h2>${kosong('Tidak ada data pada periode yang dipilih.')}`;
    }

    const stack =
        daftarDivisi.length > 0
            ? daftarDivisi
            : Array.from(new Set(annualReport.flatMap((r) => Object.keys(r.act_per_divisi ?? {}))));

    const tAct = annualReport.reduce((s, r) => s + n(r.act), 0);
    const tPlan = annualReport.reduce((s, r) => s + n(r.plan), 0);

    return `
    <h2 class="bagian">Preventive Maintenance - Periode ${esc(labelPeriode(annualReport))}</h2>
    ${kpiRow([
        ['Total jadwal (Plan)', tPlan],
        ['Terlaksana (ACT)', tAct, '#2563eb'],
        ['Belum terlaksana', Math.max(tPlan - tAct, 0), '#d97706'],
        ['Pencapaian', pct(tAct, tPlan), '#059669'],
    ])}
    <div class="card">
        <h3>Pekerjaan Selesai (ACT) vs Jadwal (Plan) per Bulan</h3>
        ${grafikPeriode(annualReport, stack)}
    </div>
    ${tabel({
        kiri: [0],
        head: ['Bulan', 'Jadwal (Plan)', 'Terlaksana (ACT)', 'Belum', 'Pencapaian'],
        rows: annualReport.map((r) => [
            `${esc(r.nama_bulan)} ${esc(r.tahun)}`,
            n(r.plan),
            `<span class="blue">${n(r.act)}</span>`,
            `<span class="amber">${Math.max(n(r.plan) - n(r.act), 0)}</span>`,
            pct(r.act, r.plan),
        ]),
        foot: ['Total', tPlan, tAct, Math.max(tPlan - tAct, 0), pct(tAct, tPlan)],
    })}`;
};

const bagianBulanan = ({ namaBulan, tahun, divisiReport, detail, totalAct, totalPlan, totalJadwal }) => `
    <h2 class="bagian">Preventive Maintenance - ${esc(namaBulan)} ${esc(tahun)}</h2>
    ${kpiRow([
        ['Total jadwal', n(totalJadwal)],
        ['Terlaksana (ACT)', n(totalAct), '#2563eb'],
        ['Belum terlaksana', n(totalPlan), '#d97706'],
        ['Pencapaian', pct(totalAct, totalJadwal), '#059669'],
    ])}
    <div class="card">
        <h3>Terlaksana vs Belum per Divisi</h3>
        ${
            divisiReport.length
                ? grafikKelompok({
                      cats: divisiReport.map((d) => d.divisi),
                      series: [
                          { name: 'Terlaksana (ACT)', color: '#2563eb', values: divisiReport.map((d) => n(d.act)) },
                          { name: 'Belum', color: '#f59e0b', values: divisiReport.map((d) => n(d.plan)) },
                      ],
                  })
                : kosong('Tidak ada jadwal preventive pada bulan ini.')
        }
    </div>

    <h3>Rincian Item (${detail.length} item)</h3>
    ${
        detail.length
            ? tabel({
                  kiri: [0, 1],
                  head: ['Divisi', 'Item Preventif', 'Jadwal', 'Terlaksana', 'Belum'],
                  rows: detail.map((it) => [
                      esc(it.divisi),
                      esc(it.item_preventif || '-'),
                      n(it.total_jadwal),
                      `<span class="blue">${n(it.act)}</span>`,
                      `<span class="amber">${n(it.plan)}</span>`,
                  ]),
              })
            : kosong('Tidak ada item pada bulan ini.')
    }`;

const bagianCheckSheet = ({ checkSheet }) => {
    const divisi = checkSheet.divisi ?? [];
    const laporan = checkSheet.laporan ?? [];
    const total = checkSheet.total ?? {};
    const rk = checkSheet.rutin?.kpi ?? {};
    const kpi = checkSheet.kpi ?? {};
    const terbuka = checkSheet.terbuka ?? [];

    if (!divisi.length || !laporan.length) {
        return `<h2 class="bagian">Check Sheet</h2>${kosong('Tidak ada data check sheet pada tahun yang dipilih.')}`;
    }

    const cats = laporan.map((m) => String(m.nama_bulan).slice(0, 3));
    const sumAbn = (k) => laporan.reduce((s, m) => s + n(m[k]), 0);

    return `
    <h2 class="bagian">Check Sheet Tahun ${esc(checkSheet.tahun)}</h2>
    ${kpiRow([
        ['Pengecekan lengkap (tahun ini)', show(rk.persen_harian, '%'), '#2563eb'],
        ['Mesin dicek hari ini', `${n(rk.mesin_selesai_hari_ini)} / ${n(rk.mesin_hari_ini)}`],
        ['Abnormality belum selesai', n(kpi.abnormal_terbuka), '#dc2626'],
        ['Total temuan abnormality', n(kpi.abnormal_total)],
    ])}
    <div class="card">
        <h3>Pengecekan Mesin Lengkap per Bulan (%)</h3>
        ${grafikKelompok({
            cats,
            suffix: '%',
            series: divisi.map((d) => ({
                name: d,
                color: warnaDivisi(d),
                values: laporan.map((m) => m.persen?.[d] ?? 0),
            })),
        })}
        <p class="note">Mesin dianggap lengkap jika semua item harian pada hari kerja tersebut tercentang.</p>
    </div>
    <div class="card">
        <h3>Abnormality per Bulan</h3>
        ${grafikTumpuk({
            data: laporan,
            label: (d) => String(d.nama_bulan).slice(0, 3),
            segmen: [
                { key: 'abn_selesai', label: 'Selesai', color: '#10b981' },
                { key: 'abn_terbuka', label: 'Belum selesai', color: '#ef4444' },
            ],
        })}
    </div>

    ${tabel({
        kiri: [0],
        head: ['Bulan', ...divisi.map((d) => `${esc(d)} (%)`), 'Abn. Selesai', 'Abn. Belum'],
        rows: laporan.map((m) => [
            esc(m.nama_bulan),
            ...divisi.map((d) => esc(show(m.persen?.[d], '%'))),
            n(m.abn_selesai),
            `<span class="red">${n(m.abn_terbuka)}</span>`,
        ]),
        foot: [
            `Total ${esc(checkSheet.tahun)}`,
            ...divisi.map((d) => esc(show(total[d]?.persen, '%'))),
            sumAbn('abn_selesai'),
            sumAbn('abn_terbuka'),
        ],
    })}

    <h3>Abnormality yang Belum Selesai</h3>
    ${
        terbuka.length
            ? tabel({
                  kiri: [0, 1, 2, 3],
                  head: ['Divisi', 'Mesin', 'Abnormality', 'PIC', 'Umur'],
                  rows: terbuka.map((a) => [
                      esc(a.divisi || '-'),
                      esc(a.mesin || '-'),
                      esc(a.abnormality),
                      esc(a.pic || '-'),
                      `<span class="${n(a.umur) > 14 ? 'red' : 'amber'}">${n(a.umur)} hari</span>`,
                  ]),
              })
            : kosong('Semua abnormality sudah selesai.')
    }`;
};

const SEGMEN_OH = [
    { key: 'tepat', label: 'Selesai tepat jadwal', color: '#10b981' },
    { key: 'geser', label: 'Selesai, bergeser', color: '#f59e0b' },
    { key: 'terlewat', label: 'Belum terlaksana', color: '#fb7185' },
    { key: 'mendatang', label: 'Belum waktunya', color: '#cbd5e1' },
    { key: 'luar', label: 'Tambahan', color: '#818cf8' },
];

const bagianOverhaul = ({ overhaul }) => {
    const data = overhaul.bulanan ?? [];
    const r = overhaul.ringkasan ?? {};
    const perhatian = overhaul.perhatian ?? [];
    const perMesin = overhaul.perMesin ?? [];

    if (!data.length) {
        return `<h2 class="bagian">Overhaul Mesin SC2</h2>${kosong('Tidak ada data overhaul pada tahun yang dipilih.')}`;
    }

    const geser = n(r.terlambat) + n(r.lebih_awal);
    const sum = (k) => data.reduce((s, d) => s + n(d[k]), 0);

    const status = (p) =>
        p.status === 'terlewat'
            ? '<span class="red">Perlu dijadwalkan ulang</span>'
            : n(p.selisih) < 0
              ? `<span class="ok">Lebih awal ${Math.abs(n(p.selisih))} minggu</span>`
              : `<span class="amber">Bergeser +${n(p.selisih)} minggu</span>`;

    return `
    <h2 class="bagian">Overhaul Mesin SC2 Tahun ${esc(overhaul.tahun)}</h2>
    ${kpiRow([
        ['Pencapaian (jatuh tempo)', `${n(r.persen_selesai).toFixed(1)}%`, '#059669'],
        ['Tepat jadwal', `${n(r.persen_tepat).toFixed(1)}%`, '#2563eb'],
        ['Selesai, bergeser', geser, '#d97706'],
        ['Belum terlaksana', n(r.overdue), '#dc2626'],
    ])}
    <div class="card">
        <h3>Rencana vs Pelaksanaan per Bulan</h3>
        ${grafikTumpuk({ data, segmen: SEGMEN_OH, label: (d) => String(d.nama_bulan).slice(0, 3) })}
    </div>

    ${tabel({
        kiri: [0],
        head: ['Bulan', 'Plan', 'Act', 'Tepat', 'Bergeser', 'Belum terlaksana', 'Belum waktunya', 'Tambahan'],
        rows: data.map((d) => [esc(d.nama_bulan), n(d.plan), n(d.act), n(d.tepat), n(d.geser), n(d.terlewat), n(d.mendatang), n(d.luar)]),
        foot: [`Total ${esc(overhaul.tahun)}`, n(overhaul.totalPlan), n(overhaul.totalAct), sum('tepat'), sum('geser'), sum('terlewat'), sum('mendatang'), sum('luar')],
    })}

    <h3>Kendala &amp; Tindak Lanjut</h3>
    ${
        perhatian.length
            ? tabel({
                  kiri: [0, 3, 4],
                  head: ['Mesin', 'Rencana', 'Aktual', 'Status', 'Kendala'],
                  rows: perhatian.map((p) => [
                      esc(p.mesin) + (p.nama ? ` / ${esc(p.nama)}` : ''),
                      esc(p.rencana),
                      esc(p.aktual || '-'),
                      status(p),
                      p.catatan ? esc(p.catatan) : '<span class="muted">Belum ada catatan</span>',
                  ]),
              })
            : kosong('Semua jadwal berjalan sesuai rencana.')
    }

    <h3>Progres per Mesin</h3>
    ${
        perMesin.length
            ? tabel({
                  kiri: [0],
                  head: ['Mesin', 'Jadwal', 'Selesai', 'Tepat', 'Bergeser', 'Belum terlaksana'],
                  rows: perMesin.map((m) => [esc(m.mesin), n(m.jadwal), n(m.selesai), n(m.tepat), n(m.bergeser), n(m.terlewat)]),
              })
            : kosong('Belum ada data mesin.')
    }`;
};

/* ------------------------------------------------------------------
| CETAK (iframe tersembunyi)
------------------------------------------------------------------ */
const printHtml = ({ html, judulFile }) => {
    const iframe = document.createElement('iframe');
    iframe.setAttribute('aria-hidden', 'true');
    iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;visibility:hidden;';
    document.body.appendChild(iframe);

    const doc = iframe.contentWindow.document;
    doc.open();
    doc.write(html);
    doc.close();

    // Nama file default "Simpan sebagai PDF" diambil dari title halaman
    const originalTitle = document.title;
    document.title = judulFile;

    iframe.contentWindow.addEventListener('afterprint', () => {
        document.title = originalTitle;
        setTimeout(() => iframe.remove(), 500);
    });

    setTimeout(() => {
        iframe.contentWindow.focus();
        iframe.contentWindow.print();
    }, 250);
};

/* ------------------------------------------------------------------
| PDF LENGKAP
| include: ['annual', 'monthly', 'checksheet', 'overhaul'] (urutan tetap)
| Tanpa argumen = semua bagian.
------------------------------------------------------------------ */
export function printLaporanLengkap(
    {
        namaBulan = 'Bulan',
        tahun,
        divisiReport = [],
        detail = [],
        totalAct = 0,
        totalPlan = 0,
        totalJadwal = 0,
        annualReport = [],
        daftarDivisi = [],
        checkSheet = { tahun: '', divisi: [], laporan: [], total: {} },
        overhaul = { tahun: '', bulanan: [], totalPlan: 0, totalAct: 0 },
        warnaDivisi: warna = {},
    },
    include = ['annual', 'monthly', 'checksheet', 'overhaul']
) {
    PETA_WARNA = warna;

    const bagian = {
        annual: () => bagianPeriode({ annualReport, daftarDivisi }),
        monthly: () => bagianBulanan({ namaBulan, tahun, divisiReport, detail, totalAct, totalPlan, totalJadwal }),
        checksheet: () => bagianCheckSheet({ checkSheet }),
        overhaul: () => bagianOverhaul({ overhaul }),
    };

    const urutan = ['annual', 'monthly', 'checksheet', 'overhaul'].filter((k) => include.includes(k));

    const body = urutan
        .map((k, i) => `<section class="${i > 0 ? 'page-break' : ''}">${bagian[k]()}</section>`)
        .join('');

    const tanggal = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric' });
    const judul = 'Laporan Maintenance';

    const html = `<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8" />
    <title>${esc(judul)} - ${esc(tanggal)}</title>
    <style>${STYLE}</style>
</head>
<body>
    <header>
        <h1>${esc(judul)}</h1>
        <p>Preventive Maintenance, Check Sheet &amp; Overhaul &middot; Dicetak ${esc(tanggal)}</p>
    </header>
    ${body}
</body>
</html>`;

    printHtml({ html, judulFile: `${judul} - ${tanggal}` });
}