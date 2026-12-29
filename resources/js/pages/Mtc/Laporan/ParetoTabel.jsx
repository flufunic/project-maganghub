const BULAN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

// Pengelompokan zona dan target mengikuti Excel "Down Time Mesin SC2" tahun 2026
const GRUP = [
    { label: 'Zona 1', zona: [1] },
    { label: 'Zona 2', zona: [2] },
    { label: 'Zona 3 & 4', zona: [3, 4] },
    { label: 'Zona 5', zona: [5] },
];
const TARGET = { 2026: { total: 900, zona: 307 } };

const angka = (n) => n.toLocaleString('id-ID');
const jumlah = (arr) => arr.reduce((a, b) => a + b, 0);

/** data = prop paretoBulanan: 12 array berisi { zona, problem, menit } */
export default function ParetoTabel({ data, tahun }) {
    if (!data) return <p className="p-4 text-sm text-slate-500">Memuat data…</p>;

    const bulanan = BULAN.map((_, i) => Object.values(data[i] ?? {}));
    const adaData = bulanan.map((rows) => rows.length > 0);

    const baris = GRUP.map((g) => ({
        label: g.label,
        nilai: bulanan.map((rows) =>
            jumlah(
                rows
                    .filter((r) => g.zona.includes(Number(String(r.zona).replace(/\D/g, ''))))
                    .map((r) => Number(r.menit) || 0),
            ),
        ),
    }));
    const total = BULAN.map((_, i) => jumlah(baris.map((b) => b.nilai[i])));
    const target = TARGET[tahun];

    const renderBaris = (label, nilai, kelas = '', batas = null, isTarget = false) => (
        <tr key={label} className={`border-t border-slate-100 ${kelas}`}>
            <td className="whitespace-nowrap px-4 py-2">{label}</td>
            {nilai.map((v, i) => (
                <td
                    key={i}
                    className={`px-3 py-2 text-right tabular-nums ${
                        batas && adaData[i] && v > batas ? 'bg-rose-50 text-rose-600' : ''
                    }`}
                >
                    {isTarget || adaData[i] ? angka(v) : '·'}
                </td>
            ))}
            <td className="px-4 py-2 text-right font-semibold tabular-nums">{angka(jumlah(nilai))}</td>
        </tr>
    );

    return (
        <div className="mt-4 overflow-x-auto rounded-xl border border-slate-200 bg-white">
            <table className="w-full text-sm">
                <thead className="bg-[#0b1b4d] text-white">
                    <tr>
                        <th className="px-4 py-3 text-left">Zona (menit)</th>
                        {BULAN.map((b) => (
                            <th key={b} className="px-3 py-3 text-right">{b}</th>
                        ))}
                        <th className="px-4 py-3 text-right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    {baris.map((b) => renderBaris(b.label, b.nilai, '', target?.zona))}
                    {renderBaris(`Total ${tahun}`, total, 'bg-slate-50 font-semibold', target?.total)}
                    {target && renderBaris('Target per zona', Array(12).fill(target.zona), 'bg-amber-50', null, true)}
                    {target && renderBaris(`Target ${tahun}`, Array(12).fill(target.total), 'bg-amber-50', null, true)}
                </tbody>
            </table>
        </div>
    );
}