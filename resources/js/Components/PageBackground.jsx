import React from 'react';

/**
 * Background halaman: statis, tanpa blur, tanpa animasi.
 * Gantikan blok "BACKGROUND" (blob blur + titik-titik + mask) di semua halaman.
 *
 * Pemakaian:  <PageBackground />   (taruh di dalam wrapper halaman)
 */
function PageBackground() {
    return (
        <div
            aria-hidden="true"
            className="pointer-events-none fixed inset-0 -z-10 print:hidden"
            style={{
                backgroundImage:
                    'radial-gradient(600px circle at 0% 0%, rgba(147,197,253,.35), transparent 60%),' +
                    'radial-gradient(600px circle at 100% 10%, rgba(165,180,252,.30), transparent 60%),' +
                    'radial-gradient(rgba(100,116,139,.12) 1px, transparent 1px)',
                backgroundSize: 'auto, auto, 22px 22px',
            }}
        />
    );
}

export default React.memo(PageBackground);