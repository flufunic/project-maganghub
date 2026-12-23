import { useEffect, useRef } from 'react';

const KUNCI = 'rrf_voice_last_id';

// false = diblokir browser
const putarNada = () =>
    new Promise((resolve) => {
        const audio = new Audio('/sounds/soundrrf.wav?v=1');
        audio.onended = () => resolve(true);
        audio.onerror = () => resolve(true); // file rusak/hilang, tetap lanjut bicara
        audio.play().catch((e) => resolve(e.name !== 'NotAllowedError'));
    });

const cariSuara = () =>
    new Promise((resolve) => {
        const synth = window.speechSynthesis;
        const pilih = () => {
            const v = synth.getVoices();
            return (
                v.find((x) => x.name === 'Google Bahasa Indonesia') ||
                v.find((x) => x.lang.toLowerCase().startsWith('id'))
            );
        };
        if (synth.getVoices().length) return resolve(pilih());
        synth.addEventListener('voiceschanged', () => resolve(pilih()), { once: true });
        setTimeout(() => resolve(pilih()), 2000);
    });

const ucapkan = async (r) => {
    const voice = await cariSuara();

    return new Promise((resolve) => {
        const u = new SpeechSynthesisUtterance(
            `Repair Request Form telah masuk, ` +
            `dari divisi ${r.division_pelapor || 'tidak diketahui'}, ` +
            `lokasi ${r.location || 'tidak diketahui'}, ` +
            `dengan masalah ${r.problem || 'belum diisi'}`
        );
        u.lang = 'id-ID';
        u.rate = 0.9;
        if (voice) u.voice = voice;

        const batas = setTimeout(() => resolve(true), 30000);
        u.onend = () => { clearTimeout(batas); resolve(true); };
        u.onerror = (e) => { clearTimeout(batas); resolve(e.error !== 'not-allowed'); };
        window.speechSynthesis.speak(u);
    });
};

export default function RrfSuaraGlobal() {
    const lastId = useRef(null);
    const antrean = useRef([]);

    useEffect(() => {
        let sibukCek = false;
        let sibukBunyi = false;
        lastId.current = localStorage.getItem(KUNCI);

        const bacakan = async () => {
            if (sibukBunyi || !antrean.current.length) return;
            sibukBunyi = true;

            if (await putarNada()) {
                while (antrean.current.length) {
                    const r = antrean.current[0];
                    if (!(await ucapkan(r))) break;
                    antrean.current.shift();
                    localStorage.setItem(KUNCI, r.id); // disimpan setelah dibacakan
                }
                if (!antrean.current.length) await putarNada();
            }

            sibukBunyi = false;
        };

        const cek = async () => {
            if (sibukCek) return;
            sibukCek = true;
            try {
                const res = await fetch(`/mtc/rrf/notif-baru?after_id=${lastId.current ?? ''}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return;

                const { items, latest_id } = await res.json();
                lastId.current = items.length ? items[items.length - 1].id : latest_id;
                antrean.current.push(...items);
                if (!antrean.current.length) localStorage.setItem(KUNCI, latest_id);
                bacakan();
            } catch (e) {
                console.error(e);
            } finally {
                sibukCek = false;
            }
        };

        window.addEventListener('pointerdown', bacakan);
        window.addEventListener('keydown', bacakan);
        cek();
        const timer = setInterval(cek, 10000);

        return () => {
            clearInterval(timer);
            window.removeEventListener('pointerdown', bacakan);
            window.removeEventListener('keydown', bacakan);
        };
    }, []);

    return null;
}