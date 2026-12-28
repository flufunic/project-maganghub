import React, { useEffect, useState } from 'react';
import { Head, router, useForm, usePage } from '@inertiajs/react';
import { Menu, Plus, Pencil, Trash2, X, Users } from 'lucide-react';
import Sidebar from '@/Components/Sidebar';
import HamburgerBadge from '@/Components/HamburgerBadge';

const card = 'rounded-2xl border border-slate-200/70 bg-white shadow-[0_1px_3px_rgba(15,23,42,0.08)]';
const input = 'mt-1.5 h-10 w-full rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-sm text-slate-700 outline-none focus:border-blue-500 focus:bg-white focus:ring-4 focus:ring-blue-500/10';
const btnPrimary = 'inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2.5 text-sm font-semibold text-white shadow-md shadow-blue-500/30 disabled:opacity-60';
const btnGhost = 'cursor-pointer rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-600 hover:bg-slate-100';
const th = 'whitespace-nowrap border-r border-white/10 bg-[#0e2060] px-4 py-3 text-[11px] font-semibold tracking-wide last:border-r-0';
const td = 'border-b border-r border-slate-100 px-4 py-3 last:border-r-0';

function Modal({ title, onClose, children }) {
    return (
        <div className="fixed inset-0 z-[120] flex items-center justify-center bg-slate-950/60 px-4 py-6">
            <div className="flex max-h-full w-full max-w-2xl flex-col overflow-hidden rounded-3xl bg-white shadow-2xl">
                <div className="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h2 className="text-base font-bold text-slate-900">{title}</h2>
                    <button type="button" onClick={onClose} aria-label="Tutup" className="cursor-pointer text-slate-400"><X className="h-4 w-4" /></button>
                </div>
                <div className="overflow-y-auto bg-slate-50/60 px-6 py-5">{children}</div>
            </div>
        </div>
    );
}

export default function Index({ users, jabatans, plants, menus }) {
    const { flash, errors: pageErrors } = usePage().props;
    const [showSidebar, setShowSidebar] = useState(false);
    const [modal, setModal] = useState(null); // 'user' | 'role'
    const [hapus, setHapus] = useState(null); // { url, nama }
    const [search, setSearch] = useState('');
    const [toast, setToast] = useState('');

    const semua = menus.map((m) => m.key);
    const form = useForm({ id: null, name: '', password: '', jabatan_id: '', plant: 'SC2', is_active: true, menu_akses: semua });
    const roleForm = useForm({ nama: '', menu_akses: [] });
    const { data, setData, errors } = form;

    useEffect(() => {
        if (!flash?.success) return undefined;
        setToast(flash.success);
        const t = setTimeout(() => setToast(''), 4000);
        return () => clearTimeout(t);
    }, [flash]);

    const jabatan = (id) => jabatans.find((j) => String(j.id) === String(id));
    const spv = jabatan(data.jabatan_id)?.role === 'pimpinan';

    const buka = (u) => {
        form.clearErrors();
        setData({
            id: u?.id ?? null,
            name: u?.name ?? '',
            password: '',
            jabatan_id: u?.jabatan_id ?? jabatans[0]?.id ?? '',
            plant: u?.plant ?? 'SC2',
            is_active: u ? !!u.is_active : true,
            menu_akses: u ? (u.menu_akses ?? semua) : (jabatans[0]?.menu_akses ?? semua),
        });
        setModal('user');
    };

    const simpan = (e) => {
        e.preventDefault();
        const opsi = { preserveScroll: true, onSuccess: () => setModal(null) };
        data.id ? form.put(`/users/${data.id}`, opsi) : form.post('/users', opsi);
    };

    const tambahRole = (e) => {
        e.preventDefault();
        roleForm.post('/users/roles', { preserveScroll: true, onSuccess: () => roleForm.reset() });
    };

    const centang = (key) =>
        setData('menu_akses', data.menu_akses.includes(key)
            ? data.menu_akses.filter((k) => k !== key)
            : [...data.menu_akses, key]);

    const centangRole = (key) =>
        roleForm.setData('menu_akses', roleForm.data.menu_akses.includes(key)
            ? roleForm.data.menu_akses.filter((k) => k !== key)
            : [...roleForm.data.menu_akses, key]);

    const galat = (pesan) => pesan && <span className="mt-1 block text-[11px] font-semibold text-red-600">{pesan}</span>;

    const tampil = users.filter((u) =>
        `${u.name} ${u.plant} ${jabatan(u.jabatan_id)?.nama ?? ''}`.toLowerCase().includes(search.trim().toLowerCase()));

    const stats = [
        ['Total user', users.length],
        ['User aktif', users.filter((u) => u.is_active).length],
        ['Akses Foreman', users.filter((u) => u.role === 'admin').length],
        ['Akses SPV', users.filter((u) => u.role === 'pimpinan').length],
    ];

    return (
        <>
            <Sidebar open={showSidebar} onClose={() => setShowSidebar(false)} />
            <Head title="Manajemen User" />

            <div className="flex min-h-screen w-full flex-col bg-slate-50 text-slate-800">
                <header className="sticky top-0 z-40 bg-gradient-to-r from-[#061033] via-[#0b1d57] to-[#12328a] shadow-md">
                    <div className="flex items-center gap-3 px-3 py-3 sm:px-5 2xl:px-8">
                        <button type="button" onClick={() => setShowSidebar(true)} aria-label="Buka menu" className="relative flex h-10 w-10 cursor-pointer items-center justify-center rounded-xl border border-white/15 bg-white/10 text-white hover:bg-white/20">
                            <Menu className="h-5 w-5" />
                            <HamburgerBadge open={showSidebar} />
                        </button>
                        <div>
                            <h1 className="text-base font-semibold text-white sm:text-lg">Manajemen User</h1>
                            <p className="text-xs text-blue-200/80">Akun, role, plant, dan hak akses menu</p>
                        </div>
                    </div>
                    <div className="h-[3px] bg-gradient-to-r from-blue-400 via-violet-400 to-cyan-300" />
                </header>

                <main className="w-full flex-1 px-3 py-4 sm:px-5 2xl:px-8">
                    <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
                        {stats.map(([label, value]) => (
                            <div key={label} className={`relative flex items-center justify-between overflow-hidden p-4 ${card}`}>
                                <div className="absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r from-blue-500 to-indigo-600" />
                                <div>
                                    <p className="text-xs font-medium text-slate-500">{label}</p>
                                    <p className="mt-1.5 text-2xl font-bold text-slate-900">{value}</p>
                                </div>
                                <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-blue-600"><Users className="h-5 w-5" /></span>
                            </div>
                        ))}
                    </div>

                    {pageErrors?.umum && <p className="mb-3 rounded-xl bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">{pageErrors.umum}</p>}

                    <section className={`overflow-hidden ${card}`}>
                        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-5 py-4">
                            <h2 className="text-lg font-bold text-slate-900">Daftar User</h2>
                            <div className="flex flex-wrap items-center gap-2">
                                <input value={search} onChange={(e) => setSearch(e.target.value)} placeholder="Cari nama / role / plant..." className="h-10 w-64 rounded-xl border border-slate-200 bg-slate-50 px-3.5 text-xs outline-none focus:border-blue-500" />
                                <button type="button" onClick={() => setModal('role')} className={btnGhost}>Kelola Role</button>
                                <button type="button" onClick={() => buka(null)} className={btnPrimary}><Plus className="h-4 w-4" /> Tambah User</button>
                            </div>
                        </div>

                        <div className="w-full overflow-x-auto">
                            <table className="w-full border-separate border-spacing-0 text-[13px]">
                                <thead className="text-white">
                                    <tr>
                                        {['No', 'Nama', 'Role', 'Plant', 'Status', 'Aksi'].map((h) => <th key={h} className={th}>{h}</th>)}
                                    </tr>
                                </thead>
                                <tbody>
                                    {tampil.length === 0 && <tr><td colSpan={6} className="py-12 text-center text-slate-400">Tidak ada user</td></tr>}
                                    {tampil.map((u, i) => (
                                        <tr key={u.id} className="even:bg-slate-50/50 hover:bg-blue-50/50">
                                            <td className={`${td} w-14 text-center text-slate-500`}>{i + 1}</td>
                                            <td className={`${td} font-semibold`}>{u.name}</td>
                                            <td className={`${td} text-center`}>{jabatan(u.jabatan_id)?.nama ?? '-'}</td>
                                            <td className={`${td} text-center`}>{u.plant}</td>
                                            <td className={`${td} text-center`}>
                                                <span className={`rounded-md px-2 py-0.5 text-[11px] font-semibold ${u.is_active ? 'bg-emerald-50 text-emerald-600' : 'bg-slate-100 text-slate-500'}`}>
                                                    {u.is_active ? 'Aktif' : 'Nonaktif'}
                                                </span>
                                            </td>
                                            <td className={td}>
                                                <div className="flex justify-center gap-1.5">
                                                    <button type="button" onClick={() => buka(u)} aria-label="Edit" className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg bg-slate-100 text-slate-600 hover:bg-slate-700 hover:text-white"><Pencil className="h-4 w-4" /></button>
                                                    <button type="button" onClick={() => setHapus({ url: `/users/${u.id}`, nama: u.name })} aria-label="Hapus" className="flex h-8 w-8 cursor-pointer items-center justify-center rounded-lg bg-red-50 text-red-600 hover:bg-red-600 hover:text-white"><Trash2 className="h-4 w-4" /></button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                </main>

                <footer className="border-t border-slate-200/70 bg-white py-3 text-center text-xs font-medium text-slate-400">
                    © {new Date().getFullYear()} PT. Fuji Seat Indonesia
                </footer>
            </div>

            {toast && <div className="fixed right-5 top-5 z-[220] rounded-2xl border border-emerald-200 bg-white px-5 py-4 text-sm font-semibold text-emerald-700 shadow-2xl">{toast}</div>}

            {modal === 'user' && (
                <Modal title={data.id ? 'Edit User' : 'Tambah User'} onClose={() => setModal(null)}>
                    <form onSubmit={simpan} className="space-y-4">
                        {galat(pageErrors?.umum)}
                        <div className="grid gap-3 text-xs font-semibold text-slate-600 sm:grid-cols-2">
                            <label>Nama (dipakai login)
                                <input className={input} value={data.name} onChange={(e) => setData('name', e.target.value)} />
                                {galat(errors.name)}
                            </label>
                            <label>Password {data.id && '(kosongkan jika tetap)'}
                                <input type="password" autoComplete="new-password" className={input} value={data.password} onChange={(e) => setData('password', e.target.value)} />
                                {galat(errors.password)}
                            </label>
                            <label>Role
                                <select className={input} value={data.jabatan_id} onChange={(e) => setData((d) => ({ ...d, jabatan_id: e.target.value, menu_akses: jabatan(e.target.value)?.menu_akses ?? semua }))}>
                                    {jabatans.map((j) => <option key={j.id} value={j.id}>{j.nama}</option>)}
                                </select>
                                {galat(errors.jabatan_id)}
                            </label>
                            <label>Plant
                                <select className={input} value={data.plant} onChange={(e) => setData('plant', e.target.value)}>
                                    {plants.map((p) => <option key={p}>{p}</option>)}
                                </select>
                                {galat(errors.plant)}
                            </label>
                        </div>

                        <label className="flex items-center gap-2 text-sm">
                            <input type="checkbox" checked={data.is_active} onChange={(e) => setData('is_active', e.target.checked)} /> Akun aktif
                        </label>

                        {[['pimpinan', 'Menu Pimpinan'], ['maintenance', 'Menu Maintenance']]
                            .filter(([grup]) => spv || grup !== 'pimpinan')
                            .map(([grup, judul]) => (
                                <fieldset key={grup} className="rounded-2xl border border-slate-100 bg-white p-4">
                                    <legend className="px-1 text-xs font-bold text-slate-700">{judul}</legend>
                                    <div className="grid gap-2 sm:grid-cols-2">
                                        {menus.filter((m) => m.grup === grup).map((m) => (
                                            <label key={m.key} className="flex items-center gap-2 text-sm">
                                                <input type="checkbox" checked={data.menu_akses.includes(m.key)} onChange={() => centang(m.key)} /> {m.label}
                                            </label>
                                        ))}
                                    </div>
                                </fieldset>
                            ))}

                        <div className="flex justify-end gap-2">
                            <button type="button" onClick={() => setModal(null)} className={btnGhost}>Batal</button>
                            <button disabled={form.processing} className={btnPrimary}>Simpan</button>
                        </div>
                    </form>
                </Modal>
            )}

            {modal === 'role' && (
                <Modal title="Kelola Role" onClose={() => setModal(null)}>
                    {galat(pageErrors?.umum)}
                    <ul className="mb-4 space-y-2">
                        {jabatans.map((j) => (
                            <li key={j.id} className="flex items-center justify-between rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm">
                                <span><b>{j.nama}</b> · {j.menu_akses ? `${j.menu_akses.length} menu` : 'semua menu'}</span>
                                <button type="button" onClick={() => setHapus({ url: `/users/roles/${j.id}`, nama: j.nama })} aria-label="Hapus" className="cursor-pointer text-red-600"><Trash2 className="h-4 w-4" /></button>
                            </li>
                        ))}
                    </ul>
                    <form onSubmit={tambahRole} className="space-y-3">
                        <label className="block text-xs font-semibold text-slate-600">Nama role baru
                            <input className={input} value={roleForm.data.nama} onChange={(e) => roleForm.setData('nama', e.target.value)} />
                            {galat(roleForm.errors.nama)}
                        </label>
                        {[['pimpinan', 'Menu Pimpinan'], ['maintenance', 'Menu Maintenance']].map(([grup, judul]) => (
                            <fieldset key={grup} className="rounded-2xl border border-slate-100 bg-white p-4">
                                <legend className="px-1 text-xs font-bold text-slate-700">{judul}</legend>
                                <div className="grid gap-2 sm:grid-cols-2">
                                    {menus.filter((m) => m.grup === grup).map((m) => (
                                        <label key={m.key} className="flex items-center gap-2 text-sm">
                                            <input type="checkbox" checked={roleForm.data.menu_akses.includes(m.key)} onChange={() => centangRole(m.key)} /> {m.label}
                                        </label>
                                    ))}
                                </div>
                            </fieldset>
                        ))}
                        {galat(roleForm.errors.menu_akses)}
                        <div className="flex justify-end">
                            <button disabled={roleForm.processing} className={btnPrimary}>Tambah Role</button>
                        </div>
                    </form>
                </Modal>
            )}

            {hapus && (
                <div className="fixed inset-0 z-[200] flex items-center justify-center bg-slate-950/60 px-4">
                    <div className="w-full max-w-sm rounded-3xl bg-white p-6 text-center shadow-2xl">
                        <h3 className="text-lg font-bold text-slate-900">Hapus {hapus.nama}?</h3>
                        <p className="mt-2 text-sm text-slate-500">Tindakan ini tidak dapat dibatalkan.</p>
                        <div className="mt-5 grid grid-cols-2 gap-2">
                            <button type="button" onClick={() => setHapus(null)} className={btnGhost}>Batal</button>
                            <button type="button" onClick={() => router.delete(hapus.url, { preserveScroll: true, onFinish: () => setHapus(null) })} className="cursor-pointer rounded-xl bg-gradient-to-r from-red-500 to-rose-600 px-4 py-2.5 text-sm font-semibold text-white">Ya, Hapus</button>
                        </div>
                    </div>
                </div>
            )}
        </>
    );
}
