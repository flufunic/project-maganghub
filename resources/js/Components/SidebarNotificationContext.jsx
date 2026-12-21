import React, { createContext, useCallback, useContext, useEffect, useMemo, useRef, useState } from 'react';
import { router } from '@inertiajs/react';

const POLL_MS = 10000;
const SOUND_STORAGE_KEY = 'sb_notif_sound';

const SidebarNotificationContext = createContext({
    counts: {},
    total: 0,
    getCount: () => 0,
    soundEnabled: true,
    toggleSound: () => {},
    playSound: () => {},
    refresh: () => {},
});

function readSoundPreference() {
    try {
        const val = localStorage.getItem(SOUND_STORAGE_KEY);
        return val === null ? true : val === '1';
    } catch {
        return true;
    }
}

function saveSoundPreference(enabled) {
    try {
        localStorage.setItem(SOUND_STORAGE_KEY, enabled ? '1' : '0');
    } catch {
        // Abaikan jika storage tidak tersedia.
    }
}

/**
 * Rapikan counts dari server: semua nilai jadi angka, nilai <= 0 dibuang.
 * Ini sumber kebenaran tunggal untuk badge sidebar, hamburger, dan bell.
 */
function normalizeCounts(counts) {
    const result = {};
    for (const [key, val] of Object.entries(counts || {})) {
        const n = Number(val) || 0;
        if (n > 0) result[key] = n;
    }
    return result;
}

/** Total SELALU dihitung dari counts, bukan dari payload.total server. */
function sumCounts(counts) {
    return Object.values(counts || {}).reduce((acc, v) => acc + (Number(v) || 0), 0);
}

function buildState(rawCounts) {
    const counts = normalizeCounts(rawCounts);
    return { counts, total: sumCounts(counts) };
}

function hasAnyCountIncreased(prevCounts, nextCounts) {
    for (const [key, val] of Object.entries(nextCounts || {})) {
        const nextVal = Number(val) || 0;
        const prevVal = Number(prevCounts?.[key]) || 0;
        if (nextVal > prevVal) {
            return true;
        }
    }
    return false;
}

export function SidebarNotificationProvider({ initialPage, children }) {
    const initialUser = initialPage?.props?.auth?.user ?? null;
    const initialCounts = initialPage?.props?.sidebarNotifications?.counts ?? {};

    const [authenticated, setAuthenticated] = useState(Boolean(initialUser));
    const [data, setData] = useState(() => buildState(initialCounts));
    const [soundEnabled, setSoundEnabled] = useState(readSoundPreference);

    const prevCountsRef = useRef(normalizeCounts(initialCounts));
    const soundEnabledRef = useRef(soundEnabled);
    const audioCtxRef = useRef(null);
    const fetchingRef = useRef(false);

    useEffect(() => {
        soundEnabledRef.current = soundEnabled;
    }, [soundEnabled]);

    // Siapkan & unlock Web AudioContext pada interaksi pengguna pertama
    useEffect(() => {
        const unlockAudio = () => {
            try {
                const AudioCtx = window.AudioContext || window.webkitAudioContext;
                if (!AudioCtx) return;

                if (!audioCtxRef.current) {
                    audioCtxRef.current = new AudioCtx();
                }

                if (audioCtxRef.current.state === 'suspended') {
                    audioCtxRef.current.resume().catch(() => {});
                }
            } catch {
                // Abaikan jika browser memblokir AudioContext
            }
        };

        window.addEventListener('pointerdown', unlockAudio, { passive: true });
        window.addEventListener('keydown', unlockAudio, { passive: true });

        return () => {
            window.removeEventListener('pointerdown', unlockAudio);
            window.removeEventListener('keydown', unlockAudio);
        };
    }, []);

    const playSound = useCallback(() => {
        try {
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;

            if (!audioCtxRef.current) {
                audioCtxRef.current = new AudioCtx();
            }

            const ctx = audioCtxRef.current;
            if (ctx.state === 'suspended') {
                ctx.resume().catch(() => {});
            }

            const now = ctx.currentTime;

            // Nada 1: C6 (1046.5 Hz)
            const osc1 = ctx.createOscillator();
            const gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(1046.5, now);
            gain1.gain.setValueAtTime(0.0001, now);
            gain1.gain.exponentialRampToValueAtTime(0.16, now + 0.02);
            gain1.gain.exponentialRampToValueAtTime(0.0001, now + 0.22);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.23);

            // Nada 2: E6 (1318.5 Hz)
            const osc2 = ctx.createOscillator();
            const gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(1318.5, now + 0.11);
            gain2.gain.setValueAtTime(0.0001, now + 0.11);
            gain2.gain.exponentialRampToValueAtTime(0.18, now + 0.13);
            gain2.gain.exponentialRampToValueAtTime(0.0001, now + 0.42);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.11);
            osc2.stop(now + 0.44);
        } catch {
            // Abaikan jika audio gagal diputar
        }
    }, []);

    const applyPayload = useCallback(
        (payload, allowSound = true) => {
            if (!payload || typeof payload !== 'object') return;

            const next = buildState(payload.counts);

            // DEBUG: nyalakan kalau angka masih tidak cocok, lalu hapus lagi.
            // const serverTotal = Number(payload.total) || 0;
            // if (serverTotal !== next.total) {
            //     console.warn('[sidebar-notif] total server != jumlah counts', { serverTotal, counts: payload.counts });
            // }

            if (allowSound && soundEnabledRef.current && hasAnyCountIncreased(prevCountsRef.current, next.counts)) {
                playSound();
            }

            prevCountsRef.current = next.counts;
            setData(next);
        },
        [playSound]
    );

    const fetchLatest = useCallback(
        async (allowSound = true) => {
            if (!authenticated || fetchingRef.current) return;

            fetchingRef.current = true;
            try {
                const res = await fetch('/sidebar-notifications', {
                    headers: {
                        Accept: 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                });

                if (!res.ok) return;

                const json = await res.json();
                applyPayload(json, allowSound);
            } catch {
                // Coba lagi pada polling berikutnya
            } finally {
                fetchingRef.current = false;
            }
        },
        [authenticated, applyPayload]
    );

    // Sinkronisasi setiap kali navigasi Inertia selesai
    useEffect(() => {
        const removeListener = router.on('success', (event) => {
            const pageProps = event?.detail?.page?.props;
            if (!pageProps) return;

            const hasUser = Boolean(pageProps.auth?.user);
            setAuthenticated(hasUser);

            if (hasUser && pageProps.sidebarNotifications) {
                applyPayload(pageProps.sidebarNotifications, true);
            } else if (!hasUser) {
                prevCountsRef.current = {};
                setData({ counts: {}, total: 0 });
            }
        });

        return () => {
            if (typeof removeListener === 'function') {
                removeListener();
            }
        };
    }, [applyPayload]);

    // Polling real-time + refresh saat tab kembali aktif
    useEffect(() => {
        if (!authenticated) return undefined;

        const timer = setInterval(() => {
            if (document.visibilityState === 'visible') {
                fetchLatest(true);
            }
        }, POLL_MS);

        const onVisibilityChange = () => {
            if (document.visibilityState === 'visible') {
                fetchLatest(true);
            }
        };

        document.addEventListener('visibilitychange', onVisibilityChange);

        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', onVisibilityChange);
        };
    }, [authenticated, fetchLatest]);

    const toggleSound = useCallback(() => {
        setSoundEnabled((prev) => {
            const next = !prev;
            saveSoundPreference(next);
            if (next) {
                playSound();
            }
            return next;
        });
    }, [playSound]);

    const value = useMemo(
        () => ({
            counts: data.counts,
            total: data.total,
            getCount: (key) => Number(data.counts?.[key]) || 0,
            soundEnabled,
            toggleSound,
            playSound,
            refresh: () => fetchLatest(false),
        }),
        [data, soundEnabled, toggleSound, playSound, fetchLatest]
    );

    return <SidebarNotificationContext.Provider value={value}>{children}</SidebarNotificationContext.Provider>;
}

export function useSidebarNotifications() {
    return useContext(SidebarNotificationContext);
}