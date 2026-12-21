import React from 'react';
import { useSidebarNotifications } from './SidebarNotificationContext';

export default function HamburgerBadge({ open = false }) {
    const { total } = useSidebarNotifications();

    if (open || !total || total <= 0) {
        return null;
    }

    const label = total > 99 ? '99+' : String(total);

    return (
        <span
            aria-label={`${total} notifikasi belum dibaca`}
            className="pointer-events-none absolute -right-1.5 -top-1.5 z-10 inline-flex min-w-[18px] items-center justify-center rounded-full bg-rose-500 px-1 py-[1px] text-[10px] font-bold leading-tight text-white shadow-md shadow-rose-950/40 ring-2 ring-slate-900/80"
        >
            <span className="absolute inset-0 animate-ping rounded-full bg-rose-400 opacity-60" />
            <span className="relative">{label}</span>
        </span>
    );
}
