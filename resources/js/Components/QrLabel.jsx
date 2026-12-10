import React, { useEffect } from 'react';
import { createPortal } from 'react-dom';
import { QRCodeSVG } from 'qrcode.react';

const NAVY = '#0a1a4d';

/* ukuran label cetak (mm): 4 kolom x 5 baris per A4 */
const CARD_W = 44;
const CARD_H = 50;
const GAP = 6;
const QR_MM = 31;

/* Isi QR = barcode dari QMOS, cadangan No. Mesin */
export const qrValueOf = (m) => String(m?.barcode || m?.no_kontrol || '');

/* QR polos, memenuhi parent-nya (parent yang menentukan ukuran).
   Di-memo: tidak digambar ulang kalau value-nya sama. */
export const QmosQr = React.memo(function QmosQr({ value, className = '' }) {
    return (
        <div className={`h-full w-full bg-white p-[6%] ${className}`}>
            <QRCodeSVG
                value={String(value || '')}
                level="M"
                bgColor="#ffffff"
                fgColor={NAVY}
                style={{ width: '100%', height: '100%', display: 'block' }}
            />
        </div>
    );
});

const PRINT_CSS = `
#qr-print-root { display: none; }
@media print {
    @page { size: A4; margin: 8mm; }
    body > *:not(#qr-print-root) { display: none !important; }
    body { background: #fff !important; }
    #qr-print-root {
        display: flex !important;
        flex-wrap: wrap;
        justify-content: center;
        gap: ${GAP}mm;
        padding: 4mm;
        background: #fff;
    }
    #qr-print-root * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
}
`;

/**
 * Cetak label langsung di halaman yang sama (tanpa tab baru).
 * Hanya dirender (dan QR-nya digambar) saat items terisi.
 * items: array unit { no_kontrol, barcode, nama_mesin, tipe_mesin, no_asset, divisi }
 */
export function PrintLabels({ items = [], onDone }) {
    useEffect(() => {
        if (!items.length) return;

        const after = () => onDone?.();
        window.addEventListener('afterprint', after);
        const t = setTimeout(() => window.print(), 300);

        return () => {
            clearTimeout(t);
            window.removeEventListener('afterprint', after);
        };
    }, [items]);

    if (!items.length) return null;

    return createPortal(
        <>
            <style>{PRINT_CSS}</style>
            <div id="qr-print-root">
                {items.map((m) => (
                    <div
                        key={m.id ?? m.no_kontrol}
                        style={{
                            width: `${CARD_W}mm`,
                            height: `${CARD_H}mm`,
                            breakInside: 'avoid',
                            pageBreakInside: 'avoid',
                            boxSizing: 'border-box',
                            border: '0.3mm dashed #94a3b8',
                            borderRadius: '4mm',
                            padding: '2mm',
                            display: 'flex',
                            flexDirection: 'column',
                            alignItems: 'center',
                            justifyContent: 'space-between',
                            background: '#fff',
                            color: NAVY,
                        }}
                    >
                        <div
                            style={{
                                width: '100%',
                                textAlign: 'center',
                                fontSize: '6.5pt',
                                fontWeight: 700,
                                textTransform: 'uppercase',
                                lineHeight: 1,
                                whiteSpace: 'nowrap',
                                overflow: 'hidden',
                                textOverflow: 'ellipsis',
                            }}
                        >
                            {m.nama_mesin || 'Mesin'}
                        </div>

                        <div style={{ width: `${QR_MM}mm`, height: `${QR_MM}mm` }}>
                            <QmosQr value={qrValueOf(m)} />
                        </div>

                        <div style={{ width: '100%', textAlign: 'center', lineHeight: 1 }}>
                            <div
                                style={{
                                    fontSize: '5.5pt',
                                    fontWeight: 600,
                                    whiteSpace: 'nowrap',
                                    overflow: 'hidden',
                                    textOverflow: 'ellipsis',
                                }}
                            >
                                {m.divisi ?? '-'} · Asset {m.no_asset ?? '-'}
                                {m.tipe_mesin ? ` · ${m.tipe_mesin}` : ''}
                            </div>
                            <div
                                style={{
                                    marginTop: '0.8mm',
                                    fontSize: '7pt',
                                    fontWeight: 700,
                                    fontFamily: 'ui-monospace, Consolas, monospace',
                                    whiteSpace: 'nowrap',
                                    overflow: 'hidden',
                                    textOverflow: 'ellipsis',
                                }}
                            >
                                {m.no_kontrol}
                            </div>
                        </div>
                    </div>
                ))}
            </div>
        </>,
        document.body
    );
}