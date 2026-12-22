import { useEffect, useRef, useState } from "react";

function ucapkan(teks) {
  const u = new SpeechSynthesisUtterance(teks);
  u.lang = "id-ID";
  u.rate = 0.95;
  window.speechSynthesis.speak(u); // otomatis antre kalau ada beberapa
}

export default function RrfVoiceNotifier() {
  const [aktif, setAktif] = useState(false);
  const lastId = useRef(null);

  useEffect(() => {
    if (!aktif) return;
    let sibuk = false;

    const cek = async () => {
      if (sibuk) return;
      sibuk = true;
      try {
        const res = await window.axios.get("/mtc/rrf/notif-baru",  {
          params: { after_id: lastId.current },
        });
        const { items, latest_id } = res.data;

        items.forEach((r) => {
            // mesin tidak diulang kalau isinya sama dengan lokasi
            const mesin = r.machine && r.machine !== r.location ? `, mesin ${r.machine}` : "";

            ucapkan(
                `R R F telah masuk, dengan masalah ${r.problem || "belum diisi"}, ` +
                `dari divisi ${r.division_pelapor || "tidak diketahui"}, ` +
                `lokasi ${r.location || "tidak diketahui"}${mesin}`
            );
        });

        lastId.current = items.length ? items[items.length - 1].id : latest_id;
      } catch (e) {
        console.error(e);
      } finally {
        sibuk = false;
      }
    };

    cek();
    const timer = setInterval(cek, 10000);
    return () => clearInterval(timer);
  }, [aktif]);

  return (
    <button
      type="button"
      onClick={() => {
        if (!aktif) ucapkan("Notifikasi suara aktif");
        setAktif(!aktif);
      }}
    >
      {aktif ? "🔊 Suara aktif" : "🔇 Aktifkan suara"}
    </button>
  );
}