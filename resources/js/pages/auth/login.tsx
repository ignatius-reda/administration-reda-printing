import { Button, Card, Input } from '@/components/design-core';
import InputError from '@/components/input-error';
import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { CircleNotch, Pause, Play } from '@phosphor-icons/react';
import { type FormEventHandler, type MouseEventHandler, useEffect, useRef, useState } from 'react';

const loginSlides = [
    { image: 'Gambar1.jpeg', position: 'object-center', message: 'Bersama, kita cetak yang terbaik.' },
    { image: 'Gambar2.jpeg', position: 'object-left', message: 'Detail rapi, pelanggan pun puas.' },
    { image: 'Gambar3.jpeg', position: 'object-right', message: 'Jaga mutu, bangun kepercayaan.' },
];

interface LoginProps {
    status?: string;
    canResetPassword: boolean;
    googleEnabled?: boolean;
}

export default function Login({ status, canResetPassword, googleEnabled = false }: LoginProps) {
    const [activeSlide, setActiveSlide] = useState(0);
    const [autoPlay, setAutoPlay] = useState(true);
    const [canAutoPlay, setCanAutoPlay] = useState(false);
    const [carouselHovered, setCarouselHovered] = useState(false);
    const slide = loginSlides[activeSlide];
    const isRotating = autoPlay && canAutoPlay && !carouselHovered;
    const { errors: pageErrors } = usePage().props;
    const { data, setData, post, processing, errors, reset } = useForm<{ email: string; password: string; remember: boolean }>({
        email: '',
        password: '',
        remember: false,
    });
    const googleChannel = useRef<BroadcastChannel | null>(null);

    useEffect(() => () => googleChannel.current?.close(), []);

    useEffect(() => {
        const preference = window.matchMedia('(min-width: 48rem) and (prefers-reduced-motion: no-preference)');
        const update = () => setCanAutoPlay(preference.matches);
        update();
        preference.addEventListener('change', update);
        return () => preference.removeEventListener('change', update);
    }, []);

    useEffect(() => {
        if (!isRotating) return;
        const timer = window.setTimeout(() => setActiveSlide((activeSlide + 1) % loginSlides.length), 6000);
        return () => window.clearTimeout(timer);
    }, [activeSlide, isRotating]);

    const openGooglePopup: MouseEventHandler<HTMLAnchorElement> = (event) => {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

        const url = new URL(event.currentTarget.href);
        const retryId = new URLSearchParams(window.location.search).get('popup');
        if (retryId && /^[a-f0-9]{32}$/.test(retryId)) {
            event.preventDefault();
            url.searchParams.set('popup', retryId);
            window.location.assign(url);
            return;
        }

        if (typeof BroadcastChannel === 'undefined') return;

        const popup = window.open('about:blank', '_blank', 'popup,width=520,height=680');
        if (!popup) return;

        event.preventDefault();
        popup.opener = null;

        const id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (byte) => byte.toString(16).padStart(2, '0')).join('');
        googleChannel.current?.close();
        const channel = new BroadcastChannel(`reda-google-${id}`);
        googleChannel.current = channel;
        channel.onmessage = ({ data }) => {
            if (typeof data !== 'string') return;

            let destination: URL;
            try {
                destination = new URL(data, window.location.href);
            } catch {
                return;
            }
            if (destination.origin !== window.location.origin || destination.protocol !== window.location.protocol) return;

            channel.postMessage('close');
            channel.close();
            window.location.replace(destination);
        };

        url.searchParams.set('popup', id);
        popup.location.replace(url);
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('login'), {
            onFinish: () => reset('password'),
        });
    };

    return (
        <div className="flex min-h-dvh flex-col items-center justify-center bg-canvas px-4 py-8 text-ink antialiased sm:px-6 md:px-3 md:py-2">
            <Head title="Masuk · Reda Printing" />

            <Card className="grid w-full max-w-[420px] overflow-hidden rounded-xl md:min-h-[632px] md:max-w-[960px] md:grid-cols-2">
                <section
                    aria-label="Galeri Reda Printing"
                    aria-roledescription="carousel"
                    onMouseEnter={() => setCarouselHovered(true)}
                    onMouseLeave={() => setCarouselHovered(false)}
                    onFocus={(event) => {
                        if (event.target.matches(':focus-visible')) setAutoPlay(false);
                    }}
                    className="relative isolate hidden min-w-0 flex-col overflow-hidden bg-black p-12 text-white md:flex"
                >
                    {loginSlides.map((item, index) => (
                        <img
                            key={item.image}
                            src={`/images/login/${item.image}`}
                            alt=""
                            loading="lazy"
                            fetchPriority={index === 0 ? 'high' : 'low'}
                            className={`absolute inset-0 -z-20 size-full object-cover motion-safe:transition-opacity motion-safe:duration-700 motion-safe:ease-in-out ${item.position} ${index === activeSlide ? 'opacity-100' : 'opacity-0'}`}
                        />
                    ))}
                    <div aria-hidden="true" className="pointer-events-none absolute inset-0 -z-10 bg-linear-to-t from-black/90 via-black/20 to-black/75" />

                    <div className="flex items-center gap-3 text-[17px] font-semibold tracking-tight">
                        <img src="/images/reda-logo.png" alt=""  width={42} height={42} />
                        <span>Reda Printing</span>
                    </div>

                    <div className="mt-auto pt-10">
                        <p aria-live={isRotating ? 'off' : 'polite'} className="max-w-[19ch] text-[32px] leading-[1.15] font-semibold tracking-tight text-balance">
                            {slide.message}
                        </p>
                        <div role="group" aria-label="Pilih foto" className="mt-7 flex items-center gap-1">
                            {loginSlides.map((item, index) => (
                                <button
                                    key={item.image}
                                    type="button"
                                    aria-label={`Foto ${index + 1}`}
                                    aria-pressed={index === activeSlide}
                                    onClick={() => setActiveSlide(index)}
                                    className="group grid size-8 cursor-pointer place-items-center rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                                >
                                    <span className={index === activeSlide ? 'h-2 w-6 rounded-full bg-white' : 'size-2 rounded-full bg-white/55 group-hover:bg-white'} />
                                </button>
                            ))}
                            {canAutoPlay && (
                                <button
                                    type="button"
                                    aria-label={autoPlay ? 'Jeda carousel' : 'Putar carousel'}
                                    onClick={() => setAutoPlay(!autoPlay)}
                                    className="ml-2 grid size-8 cursor-pointer place-items-center rounded-full border border-white/35 hover:bg-white/15 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
                                >
                                    {autoPlay ? <Pause size={14} aria-hidden="true" /> : <Play size={14} aria-hidden="true" />}
                                </button>
                            )}
                        </div>
                    </div>
                </section>

                <div className="flex min-w-0 flex-col justify-center gap-5 p-6 sm:p-8 md:gap-6 md:p-10">
                    <div className="flex items-center gap-2.5 text-sm font-semibold tracking-tight md:hidden">
                        <img src="/images/reda-logo.png" alt="" className="size-8 rounded-xl border border-hairline bg-white object-contain" width={32} height={32} />
                        <span>Reda Printing</span>
                    </div>

                    <div className="space-y-1">
                        <h1 className="text-xl leading-tight font-medium tracking-tight md:text-[23px]">Selamat datang kembali</h1>
                        <p className="text-[13px] text-ink-secondary md:text-[15px]">Masuk ke sistem administrasi dan produksi.</p>
                    </div>

                    {status && (
                        <div className="rounded-[var(--radius-control)] bg-success-soft px-3.5 py-2.5 text-[13px] font-medium text-success">
                            {status}
                        </div>
                    )}

                    {googleEnabled && (
                        <>
                            <a
                                href="/auth/google/redirect"
                                onClick={openGooglePopup}
                                aria-label="Masuk dengan Google (membuka jendela pop-up)"
                                className="focus-ring inline-flex h-11 w-full items-center justify-center gap-2.5 rounded-xl border border-border-strong bg-surface px-4 text-sm font-medium text-ink shadow-[var(--shadow-xs)] transition-colors hover:bg-surface-hover active:scale-[0.985] md:h-[45px] md:text-md"
                            >
                                <svg className="size-4 shrink-0 md:size-5" viewBox="0 0 24 24" aria-hidden="true">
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

                            <div className="flex items-center gap-3 text-[11px] tracking-wide text-ink-tertiary uppercase md:text-[13px]">
                                <div className="h-px flex-1 bg-hairline" />
                                <span>atau</span>
                                <div className="h-px flex-1 bg-hairline" />
                            </div>
                        </>
                    )}

                    <form className="flex flex-col gap-3.5 md:gap-4" onSubmit={submit}>
                        <label htmlFor="email" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink md:text-sm">
                            <span>Email</span>
                            <Input
                                id="email"
                                type="email"
                                className="rounded-xl text-base md:h-[45px] md:text-sm"
                                required
                                tabIndex={1}
                                autoComplete="email"
                                value={data.email}
                                onChange={(e) => setData('email', e.target.value)}
                                placeholder="admin@redaprinting.local"
                            />
                            <InputError message={errors.email} />
                        </label>

                        <div className="flex flex-col gap-1.5">
                            <div className="flex items-center justify-between text-[13px] md:text-sm">
                                <label htmlFor="password" className="font-medium text-ink">
                                    Password
                                </label>
                                {canResetPassword && (
                                    <Link href={route('password.request')} className="text-[12.5px] font-medium text-accent hover:underline md:text-sm" tabIndex={5}>
                                        Lupa password?
                                    </Link>
                                )}
                            </div>
                            <Input
                                id="password"
                                type="password"
                                className="rounded-xl text-base md:h-[45px] md:text-sm"
                                required
                                tabIndex={2}
                                autoComplete="current-password"
                                value={data.password}
                                onChange={(e) => setData('password', e.target.value)}
                                placeholder="Masukkan password"
                            />
                            <InputError message={errors.password} />
                        </div>

                        <label htmlFor="remember" className="flex cursor-pointer items-center gap-2.5 text-[13px] text-ink-secondary md:text-sm">
                            <input
                                id="remember"
                                name="remember"
                                type="checkbox"
                                tabIndex={3}
                                checked={data.remember}
                                onChange={(e) => setData('remember', e.target.checked)}
                                className="size-4 rounded accent-[var(--accent)]"
                            />
                            <span>Ingat saya</span>
                        </label>

                        <Button type="submit" size="lg" variant="primary" className="mt-1 w-full rounded-xl text-sm md:h-[45px] md:text-md" tabIndex={4} disabled={processing}>
                            {processing && <CircleNotch size={16} className="animate-spin" />}
                            <span>{processing ? 'Memproses...' : 'Masuk'}</span>
                        </Button>
                    </form>
                    <p className="text-center text-xs text-ink-tertiary md:text-[15px]">Akses khusus tim Reda Printing.</p>
                </div>
            </Card>
        </div>
    );
}
