// Daftar model problem dari Excel Reduce Pareto Problem Mesin (bagian REPORT PROBLEM MESIN).
const HEADREST = [
    "Selang bocor",
    "cleaning eror",
    "kanagata nabrak",
    "kanagata tidak center",
    "Table berhenti mendadak",
    "sensor rusak",
    "Bearing macet",
    "cylinder rusak",
    "air loading eror",
    "Motor pompa rusak",
    "nozzle iso kotor",
    "nozzle poly kotor",
    "Inverter rusak",
    "o-ring rusak",
    "Propibus eror",
    "pompa matering tidak jalan",
    "Benang brudul",
    "Jahitan Kencang Kendor",
    "Kendor 1 langkah",
    "suhu naik",
];

const SAIDAN = [
    "Potongan tidak rata",
    "Drill tidak jalan",
    "Piringan kotor",
    "Selang sobek",
    "z-axis eror",
    "Belt putus",
    "grinstone rusak",
    "table brush rusak",
    "grinstone bracket rusak",
    "pisau patah",
    "Vacum tidak jalan",
    "detecting pin tidak lurus",
    "Label terlalu panas",
    "valve eror",
    "pc.board eror",
    "elbow bocor",
    "sensor eror",
    "cylinder eror",
    "motor rusak",
    "cable putus",
];

const SEWING = [
    "Jahitan kendor",
    "jahitan kerut/kusut",
    "Jahitan kencang kendor",
    "Jahitan tidak stabil",
    "Jahitan loncat",
    "Jahitan brudul/putusan",
    "Nat tidak ketemu",
    "Pisau tidak motong",
    "Kuncian kendor",
    "Pot benang pendek",
    "Pedal erorr",
    "Jahitan mental",
    "Sepatu tdk naik",
    "Sekoci kusut",
    "Patah jarum",
    "Kendor 1 langkah",
    "Mesin tidak mengunci",
    "Baut stik balik patah",
    "Mentok/macet",
    "Jahitan napak",
];

const UTILITY = [
    "Potongan tidak rata",
    "Drill tidak jalan",
    "Piringan kotor",
    "Selang sobek",
    "z-axis eror",
    "Belt putus",
    "grinstone rusak",
    "table brush rusak",
    "grinstone bracket rusak",
    "pisau patah",
    "filter kotor",
    "detecting pin tidak lurus",
    "spaceer collar rusak",
    "valve eror",
    "pc.board eror",
    "elbow bocor",
    "sensor eror",
    "cylinder eror",
    "motor rusak",
    "cable putus",
    "motor fan tidak berputar",
];

// kode zona -> daftar problem (Zona 3 dan 4 sama-sama Sewing)
const MASTER = { '1': HEADREST, '2': SAIDAN, '3': SEWING, '4': SEWING, '5': UTILITY };

// abaikan beda huruf besar/kecil dan spasi ganda saat mencocokkan
const kunci = (s) => String(s ?? '').trim().replace(/\s+/g, ' ').toLowerCase();

/** Semua problem master selalu tampil; problem baru dari RRF ditambahkan di bawahnya. */
export default function gabungProblem(zona, rows = [], jumlahHari) {
    const baru = (nama) => ({ problem: nama, hari: Array(jumlahHari).fill(0), total: 0, frekuensi: 0 });
    const peta = new Map((MASTER[String(zona)] ?? []).map((nama) => [kunci(nama), baru(nama)]));

    rows.forEach((r) => {
        const k = kunci(r.problem);
        if (!peta.has(k)) peta.set(k, baru(r.problem));

        const t = peta.get(k);
        t.hari = t.hari.map((v, i) => v + (Number(r.hari?.[i]) || 0));
        t.total += Number(r.total) || 0;
        t.frekuensi += Number(r.frekuensi) || 0;
    });

    return [...peta.values()];
}

// Daftar line per zona (nama mengikuti yang dipakai di data kejadian/RRF)
const LINE = {
    '1': ['Headrest Line 1', 'Headrest Line 2', 'Headrest Line 3', 'Headrest Sewing'],
    '2': [
        ...[1, 2, 3, 4, 5, 6, 7].map((n) => `Shima Seiki ${n} & Entangki ${n}`),
        'Welder 1 & 2', 'Pp Solite 1,2 & 3', 'Kasime Botan 1 , 2 & 3', 'Press hidrolik',
    ],
    '3': ['SEWING D14N', 'SEWING D52L', 'SEWING D74A'],
    '4': ['SEWING D55L', 'SEWING D26A'],
    '5': ['Kompressor 1', 'Kompressor 2', 'Kompressor 3', 'Dry Kompressor 1', 'Dry Kompressor 2', 'Generator', 'Joki Pump', 'Boster Pump', 'Colling Tower'],
};

// cocokkan nama line tanpa melihat huruf besar/kecil, spasi, dan tanda baca
const kunciLine = (s) => String(s ?? '').toLowerCase().replace(/[^a-z0-9]/g, '');

/** Semua line zona selalu tampil; line lain dari RRF ditambahkan di bawahnya. */
export function gabungLine(zona, rows = [], jumlahHari) {
    const baru = (nama) => ({ line: nama, hari: Array(jumlahHari).fill(0), total: 0, frekuensi: 0 });
    const peta = new Map((LINE[String(zona)] ?? []).map((nama) => [kunciLine(nama), baru(nama)]));

    rows.forEach((r) => {
        const k = kunciLine(r.line);
        if (!peta.has(k)) peta.set(k, baru(r.line));

        const t = peta.get(k);
        t.hari = t.hari.map((v, i) => v + (Number(r.hari?.[i]) || 0));
        t.total += Number(r.total) || 0;
        t.frekuensi += Number(r.frekuensi) || 0;
    });

    return [...peta.values()];
}