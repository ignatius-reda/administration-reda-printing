import { Button, Card, Input } from '@/components/design-core';
import InputError from '@/components/input-error';
import { Head, Link, useForm } from '@inertiajs/react';
import { CircleNotch } from '@phosphor-icons/react';
import { type FormEventHandler } from 'react';

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
}

export default function Login({ status, canResetPassword }: LoginProps) {
    const { data, setData, post, processing, errors, reset } = useForm({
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
