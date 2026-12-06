import { Button, Card, Input } from '@/components/design-core';
import InputError from '@/components/input-error';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { CircleNotch } from '@phosphor-icons/react';
import { type FormEventHandler } from 'react';

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
    googleEnabled?: boolean;
}

export default function Login({ status, canResetPassword, googleEnabled = false }: LoginProps) {
    const { errors: pageErrors } = usePage().props;
    const { data, setData, post, processing, errors, reset } = useForm<{ email: string; password: string; remember: boolean }>({
        email: '',
        password: '',
        remember: false,
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <div className="flex min-h-dvh flex-col items-center justify-center bg-canvas px-4 py-10 text-ink antialiased">
            <Head title="Masuk · Reda Printing" />

            <div className="w-full max-w-[400px]">
                <div className="mb-6 flex flex-col items-center text-center">
                    <img
                        src="/images/reda-logo.png"
                        alt="Logo Reda Printing"
                        className="mb-3 h-14 w-14 rounded-full border border-hairline bg-white object-contain shadow-[var(--shadow-card)]"
                        width={56}
                        height={56}
                    />
                    <h1 className="text-[24px] font-semibold tracking-[-0.03em] text-ink">Reda Printing</h1>
                    <p className="mt-1 text-[13.5px] text-ink-secondary">Masuk ke sistem administrasi &amp; produksi</p>
                </div>

                <Card className="p-6">
                    {status && (
                        <div className="mb-4 rounded-[12px] bg-success-soft px-3.5 py-2.5 text-center text-[13px] font-medium text-success">
                            {status}
                        </div>
                    )}

                    {googleEnabled && (
                        <>
                            <a
                                href="/auth/google/redirect"
                                className="focus-ring inline-flex h-11 w-full items-center justify-center gap-2.5 rounded-full border border-hairline bg-surface px-5 text-[14px] font-medium text-ink shadow-[var(--shadow-xs)] transition-colors hover:bg-surface-hover active:scale-[0.985]"
                            >
                                <svg className="h-4 w-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                                    <path
                                        fill="#4285F4"
                                        d="M23.49 12.27c0-.79-.07-1.54-.2-2.27H12v4.3h6.45a5.52 5.52 0 0 1-2.39 3.62v3.01h3.87c2.26-2.08 3.56-5.15 3.56-8.66Z"
                                    />
                                    <path
                                        fill="#34A853"
                                        d="M12 24c3.24 0 5.95-1.07 7.93-2.91l-3.87-3.01c-1.07.72-2.44 1.14-4.06 1.14-3.12 0-5.77-2.11-6.72-4.95H1.28v3.1A12 12 0 0 0 12 24Z"
                                    />
                                    <path
                                        fill="#FBBC05"
                                        d="M5.28 14.27A7.2 7.2 0 0 1 4.9 12c0-.79.14-1.56.38-2.27v-3.1H1.28A12 12 0 0 0 0 12c0 1.94.46 3.77 1.28 5.37l4-3.1Z"
                                    />
                                    <path
                                        fill="#EA4335"
                                        d="M12 4.78c1.76 0 3.34.61 4.58 1.8l3.44-3.44C17.94 1.19 15.23 0 12 0A12 12 0 0 0 1.28 6.63l4 3.1C6.23 6.89 8.88 4.78 12 4.78Z"
                                    />
                                </svg>
                                <span>Masuk dengan Google</span>
                            </a>
                            <InputError message={pageErrors.google} />

                            <div className="my-4 flex items-center gap-3 text-[12px] text-ink-tertiary">
                                <div className="h-px flex-1 bg-hairline" />
                                <span>atau masuk dengan email</span>
                                <div className="h-px flex-1 bg-hairline" />
                            </div>
                        </>
                    )}

                    <form className="flex flex-col gap-4" onSubmit={submit}>
                        <label htmlFor="email" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                            <span>Email</span>
                            <Input
                                id="email"
                                type="email"
                                required
                                autoFocus
                                tabIndex={1}
                                autoComplete="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="admin@redaprinting.local"
                            />
                            <InputError message={errors.email} />
                        </label>

                        <div className="flex flex-col gap-1.5">
                            <div className="flex items-center justify-between text-[13px]">
                                <label htmlFor="password" className="font-medium text-ink">
                                    Password
                                </label>
                                {canResetPassword && (
                                    <Link href={route('password.request')} className="text-[12.5px] font-medium text-accent hover:underline" tabIndex={5}>
                                        Lupa password?
                                    </Link>
                                )}
                            </div>
                            <Input
                                id="password"
                                type="password"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                placeholder="Masukkan password"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <label htmlFor="remember" className="flex cursor-pointer items-center gap-2.5 text-[13px] text-ink-secondary">
                            <input
                                id="remember"
                                name="remember"
                                type="checkbox"
                                tabIndex={3}
                                checked={data.remember}
                                onChange={(e) => setData('remember', e.target.checked)}
                                className="h-4 w-4 rounded accent-[var(--accent)]"
                            />
                            <span>Ingat saya</span>
                        </label>

                        <Button type="submit" size="lg" pill variant="primary" className="mt-1 w-full" tabIndex={4} disabled={processing}>
                            {processing && <CircleNotch size={16} className="animate-spin" />}
                            <span>{processing ? 'Memproses...' : 'Masuk'}</span>
                        </Button>
                    </form>
                </Card>
            </div>
        </div>
    );
}
