import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

const inputClass =
    'h-12 w-full rounded-xl border border-slate-300 bg-white px-4 text-sm text-slate-900 outline-none placeholder:text-slate-400 hover:border-slate-400 focus:border-sky-400 focus:ring-2 focus:ring-sky-400/30';

export default function Login() {
    const { data, setData, post, processing } = useForm({
        name: '',
        password: '',
    });

    const [alert, setAlert] = useState('');
    const [showPassword, setShowPassword] = useState(false);

    const change = (field) => (e) => {
        setData(field, e.target.value);
        setAlert('');
    };

    const submit = (e) => {
        e.preventDefault();

        const noName = !data.name.trim();
        const noPass = !data.password.trim();

        if (noName || noPass) {
            setAlert(
                noName && noPass
                    ? 'Username dan password harus diisi.'
                    : noName
                      ? 'Username harus diisi.'
                      : 'Password harus diisi.'
            );
            return;
        }

        setAlert('');

        post('/login', {
            onFinish: () => {
                setTimeout(() => {
                    if (window.location.pathname === '/login') {
                        setAlert('Username atau password salah.');
                    }
                }, 100);
            },
        });
    };

    return (
        <>
            <Head title="Login" />

            <div className="flex min-h-screen items-center justify-center bg-gradient-to-br from-[#030a22] via-[#0a1f5c] to-[#0e4a9a] px-4 py-10">
                <div className="w-full max-w-md">
                    <div className="overflow-hidden rounded-2xl border border-white/15 bg-[#080d2b] shadow-2xl shadow-black/40">
                        <div className="h-1 bg-gradient-to-r from-sky-400 to-blue-600" />

                        <div className="p-7 sm:p-9">
                            <div className="flex items-center gap-3">
                                <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-sky-400 to-blue-700 text-white">
                                    <svg
                                        viewBox="0 0 24 24"
                                        fill="none"
                                        stroke="currentColor"
                                        strokeWidth="1.8"
                                        strokeLinecap="round"
                                        strokeLinejoin="round"
                                        className="h-6 w-6"
                                        aria-hidden="true"
                                    >
                                        <path d="M14.7 6.3a4 4 0 0 0-5.4 5.1L3.6 17.1a1.9 1.9 0 0 0 2.7 2.7l5.7-5.7a4 4 0 0 0 5.1-5.4l-2.6 2.6-2.4-.6-.6-2.4 2.6-2.6Z" />
                                    </svg>
                                </span>
                                <div>
                                    <h1 className="text-xl font-bold text-white">Sistem Maintenance</h1>
                                    <p className="text-sm text-[#8f9bd1]">Masuk untuk melanjutkan</p>
                                </div>
                            </div>

                            {alert && (
                                <div
                                    role="alert"
                                    className="mt-6 rounded-xl border border-red-400/30 bg-red-500/10 px-4 py-3 text-sm text-red-200"
                                >
                                    {alert}
                                </div>
                            )}

                            <form onSubmit={submit} className="mt-7 space-y-5" noValidate>
                                <div>
                                    <label htmlFor="username" className="mb-2 block text-sm font-medium text-slate-300">
                                        Username
                                    </label>
                                    <input
                                        id="username"
                                        type="text"
                                        value={data.name}
                                        onChange={change('name')}
                                        placeholder="Masukkan username"
                                        autoComplete="username"
                                        autoFocus
                                        className={inputClass}
                                    />
                                </div>

                                <div>
                                    <label htmlFor="password" className="mb-2 block text-sm font-medium text-slate-300">
                                        Password
                                    </label>
                                    <div className="relative">
                                        <input
                                            id="password"
                                            type={showPassword ? 'text' : 'password'}
                                            value={data.password}
                                            onChange={change('password')}
                                            placeholder="Masukkan password"
                                            autoComplete="current-password"
                                            className={`${inputClass} pr-14`}
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setShowPassword((v) => !v)}
                                            aria-label={showPassword ? 'Sembunyikan password' : 'Lihat password'}
                                            className="absolute inset-y-0 right-0 flex items-center rounded-r-xl px-4 text-black"
                                        >
                                            <svg
                                                viewBox="0 0 24 24"
                                                fill="none"
                                                stroke="currentColor"
                                                strokeWidth="1.8"
                                                strokeLinecap="round"
                                                strokeLinejoin="round"
                                                className="h-5 w-5"
                                                aria-hidden="true"
                                            >
                                                <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12Z" />
                                                <circle cx="12" cy="12" r="3" />
                                                {showPassword && <path d="M3 3l18 18" />}
                                            </svg>
                                        </button>
                                    </div>
                                </div>

                                <button
                                    type="submit"
                                    disabled={processing}
                                    className="h-12 w-full rounded-xl bg-gradient-to-r from-sky-500 to-blue-600 text-sm font-bold text-white hover:brightness-110 focus:outline-none focus-visible:ring-4 focus-visible:ring-sky-400/40 disabled:opacity-60"
                                >
                                    {processing ? 'Memproses...' : 'Masuk'}
                                </button>
                            </form>

                            <Link href="/" className="mt-5 block text-center text-sm text-[#8f9bd1] hover:text-white">
                                Kembali ke dashboard
                            </Link>
                        </div>
                    </div>

                    <p className="mt-6 text-center text-xs text-white/50">
                        © {new Date().getFullYear()} Maintenance Management System
                    </p>
                </div>
            </div>
        </>
    );
}