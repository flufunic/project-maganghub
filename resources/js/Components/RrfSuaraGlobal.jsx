import { useEffect, useRef } from 'react';

export default function RrfSuaraGlobal() {
    const lastId = useRef(null);
    const antrean = useRef([]);
    const bolehBunyi = useRef(false);

    useEffect(() => {
        let sibuk = false;

        const bacakan = () => {
            if (!bolehBunyi.current || !antrean.current.length) return;

            const items = antrean.current.splice(0);

            const putarNada = (selesai) => {
                const audio = new Audio('/sounds/soundrrf.wav?v=1');
                if (selesai) audio.onended = selesai;
                audio.play().catch(() => selesai?.());
            };

            const ngomong = () =>
                items.forEach((r, i) => {
                    const u = new SpeechSynthesisUtterance(
                        `Repair Request Form telah masuk, ` +
                        `dari divisi ${r.division_pelapor || 'tidak diketahui'}, ` +
                        `lokasi ${r.location || 'tidak diketahui'}, ` +
                        `dengan masalah ${r.problem || 'belum diisi'}`
                    );
                    u.lang = 'id-ID';

                    const voices = window.speechSynthesis.getVoices();
                    const voice =
                        voices.find((v) => v.name === 'Google Bahasa Indonesia') ||
                        voices.find((v) => v.lang.startsWith('id'));
                    if (voice) u.voice = voice;

                    u.volume = 1;
                    u.rate = 0.9;

                    // nada penutup setelah kalimat terakhir selesai
                    if (i === items.length - 1) u.onend = () => putarNada();

                    window.speechSynthesis.speak(u);
                });

            // nada pembuka, lalu baca
            putarNada(ngomong);
        };

        const cek = async () => {
            if (sibuk) return;
            sibuk = true;
            try {
                const res = await fetch(`/mtc/rrf/notif-baru?after_id=${lastId.current ?? ''}`, {
                    headers: { Accept: 'application/json' },
                });
                if (!res.ok) return; // belum login atau bukan admin/pimpinan

                const { items, latest_id } = await res.json();
                lastId.current = items.length ? items[items.length - 1].id : latest_id;
                antrean.current.push(...items);
                bacakan();
            } catch (e) {
                console.error(e);
            } finally {
                sibuk = false;
            }
        };

        // browser baru mengizinkan suara setelah ada klik atau tombol ditekan
        const aktifkan = () => {
            bolehBunyi.current = true;
            bacakan();
        };

        window.addEventListener('pointerdown', aktifkan);
        window.addEventListener('keydown', aktifkan);
        cek();
        const timer = setInterval(cek, 10000);

        return () => {
            clearInterval(timer);
            window.removeEventListener('pointerdown', aktifkan);
            window.removeEventListener('keydown', aktifkan);
        };
    }, []);

    return null;
}