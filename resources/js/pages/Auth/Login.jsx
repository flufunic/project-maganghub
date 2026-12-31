import React, { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';

const inputClass =
    'h-14 w-full rounded-xl border border-transparent bg-slate-100 px-5 text-base text-slate-900 outline-none placeholder:text-slate-400 focus:border-[#0f2f66] focus:bg-white';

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

            <div className="flex min-h-[100dvh] w-full flex-col bg-white md:flex-row">
                {/* Form */}
                <main className="flex flex-1 flex-col items-center justify-center px-6 py-10 sm:px-12">
                    <img src="/images/logo-mms.png" alt="Logo MMS" className="h-24 w-24 object-contain sm:h-28 sm:w-28" />
                    <h1 className="mt-5 text-4xl font-bold text-[#0a1f44] sm:text-5xl">Sign In</h1>
                    <p className="mt-3 text-center text-sm text-slate-500 sm:text-base">Masuk dengan username dan password</p>

                    {alert && (
                        <p role="alert" className="mt-4 w-full max-w-md rounded-lg bg-red-50 px-4 py-3 text-center text-sm text-red-700">
                            {alert}
                        </p>
                    )}

                    <form onSubmit={submit} className="mt-8 flex w-full max-w-md flex-col items-center gap-4" noValidate>
                        <input
                            type="text"
                            aria-label="Username"
                            placeholder="Username"
                            value={data.name}
                            onChange={change('name')}
                            autoComplete="username"
                            autoFocus
                            className={inputClass}
                        />

                        <div className="relative w-full">
                            <input
                                type={showPassword ? 'text' : 'password'}
                                aria-label="Password"
                                placeholder="Password"
                                value={data.password}
                                onChange={change('password')}
                                autoComplete="current-password"
                                className={`${inputClass} pr-28`}
                            />
                            <button
                                type="button"
                                onClick={() => setShowPassword((v) => !v)}
                                className="absolute inset-y-0 right-0 cursor-pointer px-4 text-sm font-medium text-slate-500 hover:text-[#0f2f66]"
                            >
                                {showPassword ? 'Sembunyikan' : 'Tampilkan'}
                            </button>
                        </div>

                        <button
                            type="submit"
                            disabled={processing}
                            className="mt-2 h-14 w-full cursor-pointer rounded-xl bg-[#0f2f66] px-12 text-base font-bold uppercase tracking-wide text-white hover:bg-[#0a1f44] focus-visible:ring-4 focus-visible:ring-blue-300 disabled:cursor-wait disabled:opacity-60"
                        >
                            {processing ? 'Memproses...' : 'Sign In'}
                        </button>
                    </form>
                </main>

                {/* Panel lengkung */}
                <aside className="flex flex-col items-center justify-center bg-gradient-to-br from-[#1a4690] to-[#0a1f44] rounded-t-[40px] px-6 py-8 text-center text-white md:w-1/2 md:rounded-none md:rounded-l-[100px] md:py-10 lg:rounded-l-[180px]">
                    <h2 className="text-3xl font-bold lg:text-5xl">Halo!</h2>
                    <p className="mt-4 max-w-md text-sm leading-relaxed text-blue-100 lg:text-lg">
                        Maintenance Management System
                        <br />
                        PT. Fuji Seat Indonesia
                    </p>
                    <Link
                        href="/"
                        className="mt-6 rounded-lg border border-white/70 px-10 py-2.5 text-xs font-bold uppercase tracking-wide hover:bg-white hover:text-[#0a1f44]"
                    >
                        Dashboard
                    </Link>
                </aside>
            </div>
        </>
    );
}