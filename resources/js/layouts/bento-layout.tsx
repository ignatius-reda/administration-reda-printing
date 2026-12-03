import { SegmentedControl, Toaster } from '@/components/design-core';
import { cn } from '@/lib/cn';
import { springs } from '@/lib/motion';
import { type SharedData } from '@/types';
import { Link, router, usePage } from '@inertiajs/react';
import {
    Calculator,
    ClipboardText,
    FileText,
    List,
    Moon,
    Palette,
    Receipt,
    SidebarSimple,
    SignOut,
    SquaresFour,
    Sun,
    Wallet,
    X,
} from '@phosphor-icons/react';
import { motion } from 'motion/react';
import { type ComponentType, type PropsWithChildren, useEffect, useState } from 'react';

export type Segment = 'broker' | 'real';
type ThemeMode = 'light' | 'dark';
type AccentMode = 'blue' | 'ink';

interface BentoLayoutProps extends PropsWithChildren {
    activeTab: 'ringkasan' | 'daftar' | 'spk' | 'inv' | 'keuangan' | 'kalkulator';
    segment?: Segment;
    onSegmentChange?: (segment: Segment) => void;
}

const NAV_ITEMS: Array<{
    key: BentoLayoutProps['activeTab'];
    label: string;
    href: string;
    icon: ComponentType<{ size?: number; weight?: 'regular' | 'fill' | 'bold'; className?: string }>;
}> = [
    { key: 'ringkasan', label: 'Ringkasan', href: '/dashboard', icon: SquaresFour },
    { key: 'daftar', label: 'Daftar Job', href: '/jobs', icon: ClipboardText },
    { key: 'spk', label: 'SPK', href: '/spk', icon: FileText },
    { key: 'inv', label: 'Invoice', href: '/invoices', icon: Receipt },
    { key: 'keuangan', label: 'Keuangan', href: '/finance', icon: Wallet },
    { key: 'kalkulator', label: 'Kalkulator', href: '/calculator', icon: Calculator },
];

const COLLAPSE_KEY = 'reda_sidebar_collapsed';
const THEME_KEY = 'reda_dc_theme';
const ACCENT_KEY = 'reda_dc_accent';

export default function BentoLayout({ activeTab, segment = 'broker', onSegmentChange, children }: BentoLayoutProps) {
    const { auth } = usePage<SharedData>().props;
    const [collapsed, setCollapsed] = useState<boolean>(() => {
        if (typeof window === 'undefined') return false;
        return window.localStorage.getItem(COLLAPSE_KEY) === '1';
    });
    const [theme, setTheme] = useState<ThemeMode>(() => {
        if (typeof window === 'undefined') return 'light';
        return window.localStorage.getItem(THEME_KEY) === 'dark' ? 'dark' : 'light';
    });
    const [accent, setAccent] = useState<AccentMode>(() => {
        if (typeof window === 'undefined') return 'blue';
        return window.localStorage.getItem(ACCENT_KEY) === 'ink' ? 'ink' : 'blue';
    });
    const [mobileOpen, setMobileOpen] = useState(false);

    useEffect(() => {
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(COLLAPSE_KEY, collapsed ? '1' : '0');
        }
    }, [collapsed]);

    useEffect(() => {
        if (typeof document === 'undefined') return;
        document.documentElement.setAttribute('data-theme', theme);
        window.localStorage.setItem(THEME_KEY, theme);
    }, [theme]);

    useEffect(() => {
        if (typeof document === 'undefined') return;
        document.documentElement.setAttribute('data-accent', accent);
        window.localStorage.setItem(ACCENT_KEY, accent);
    }, [accent]);

    useEffect(() => {
        if (!mobileOpen) return;
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') setMobileOpen(false);
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [mobileOpen]);

    const toggleTheme = () => setTheme((prev) => (prev === 'light' ? 'dark' : 'light'));
    const toggleAccent = () => setAccent((prev) => (prev === 'blue' ? 'ink' : 'blue'));

    const renderNavList = (isCollapsed: boolean, scope: 'desktop' | 'mobile', onNavigate?: () => void) => (
        <nav aria-label="Menu utama" className="flex flex-col gap-1">
            {NAV_ITEMS.map((item) => {
                const Icon = item.icon;
                const isActive = item.key === activeTab;

                return (
                    <Link
                        key={item.key}
                        href={item.href}
                        onClick={onNavigate}
                        title={isCollapsed ? item.label : undefined}
                        aria-label={isCollapsed ? item.label : undefined}
                        aria-current={isActive ? 'page' : undefined}
                        className={cn(
                            'focus-ring relative flex items-center rounded-[12px] font-medium tracking-[-0.01em] transition-colors duration-150 active:scale-[0.98]',
                            isCollapsed ? 'mx-auto h-10 w-10 justify-center' : 'h-10 gap-3 px-3 text-[14px]',
                            isActive ? 'text-accent' : 'text-ink-secondary hover:bg-surface-hover hover:text-ink',
                        )}
                    >
                        {isActive && (
                            <motion.span
                                layoutId={`nav-active-${scope}`}
                                transition={springs.snappy}
                                className="absolute inset-0 -z-10 rounded-[12px] bg-accent-soft"
                            />
                        )}
                        <Icon size={18} weight={isActive ? 'fill' : 'regular'} className="shrink-0" />
                        {!isCollapsed && <span className="truncate">{item.label}</span>}
                    </Link>
                );
            })}
        </nav>
    );

    return (
        <div className="min-h-dvh bg-canvas font-sans text-ink antialiased">
            <Toaster theme={theme} />

            {/* Mobile Top Vibrancy Bar */}
            <header className="vibrancy sticky top-2.5 z-30 mx-3 mt-2.5 flex items-center justify-between gap-2 rounded-[18px] border border-hairline px-3 py-2 shadow-[var(--shadow-card)] md:hidden">
                <div className="flex items-center gap-2.5">
                    <button
                        type="button"
                        onClick={() => setMobileOpen(true)}
                        aria-label="Buka menu sidebar"
                        aria-expanded={mobileOpen}
                        className="focus-ring inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-[10px] bg-surface-secondary text-ink transition-transform active:scale-[0.96]"
                    >
                        <List size={18} weight="bold" />
                    </button>
                    <Link href="/dashboard" className="flex items-center gap-2">
                        <img
                            src="/images/reda-logo.png"
                            alt="Logo Reda Printing"
                            className="h-8 w-8 rounded-full border border-hairline bg-white object-contain"
                            width={32}
                            height={32}
                        />
                        <span className="text-[15px] font-semibold tracking-[-0.02em] text-ink">Reda Printing</span>
                    </Link>
                </div>

                {onSegmentChange && (
                    <SegmentedControl
                        size="sm"
                        aria-label="Segmen customer"
                        value={segment}
                        onValueChange={onSegmentChange}
                        options={[
                            { value: 'broker', label: 'Broker' },
                            { value: 'real', label: 'Terima Jadi' },
                        ]}
                    />
                )}
            </header>

            {/* Mobile Slide-Over Drawer */}
            {mobileOpen && (
                <div className="fixed inset-0 z-50 flex md:hidden" role="dialog" aria-modal="true" aria-label="Navigasi utama">
                    <div className="fixed inset-0 bg-[var(--bg-scrim)] backdrop-blur-[6px]" onClick={() => setMobileOpen(false)} />
                    <aside className="relative z-10 flex h-full w-[276px] max-w-[85vw] flex-col justify-between border-r border-hairline bg-surface p-4 shadow-[var(--shadow-dialog)]">
                        <div>
                            <div className="mb-5 flex items-center justify-between gap-2">
                                <Link href="/dashboard" onClick={() => setMobileOpen(false)} className="flex items-center gap-2.5">
                                    <img
                                        src="/images/reda-logo.png"
                                        alt="Logo Reda Printing"
                                        className="h-9 w-9 rounded-full border border-hairline bg-white object-contain"
                                        width={36}
                                        height={36}
                                    />
                                    <div>
                                        <div className="text-[15px] leading-tight font-semibold tracking-[-0.02em] text-ink">Reda Printing</div>
                                        <div className="text-[12px] text-ink-tertiary">Administrasi &amp; Produksi</div>
                                    </div>
                                </Link>
                                <button
                                    type="button"
                                    onClick={() => setMobileOpen(false)}
                                    aria-label="Tutup menu"
                                    className="focus-ring inline-flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-surface-secondary text-ink-secondary hover:text-ink"
                                >
                                    <X size={15} weight="bold" />
                                </button>
                            </div>
                            {renderNavList(false, 'mobile', () => setMobileOpen(false))}
                        </div>

                        <div className="flex flex-col gap-3 border-t border-hairline pt-3.5">
                            <div className="flex items-center gap-2">
                                <button
                                    type="button"
                                    onClick={toggleTheme}
                                    className="focus-ring inline-flex h-9 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-hairline bg-surface-secondary text-[12px] font-medium text-ink transition-transform active:scale-[0.97]"
                                >
                                    {theme === 'light' ? <Moon size={15} /> : <Sun size={15} />}
                                    <span>{theme === 'light' ? 'Dark' : 'Light'}</span>
                                </button>
                                <button
                                    type="button"
                                    onClick={toggleAccent}
                                    className="focus-ring inline-flex h-9 flex-1 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-hairline bg-surface-secondary text-[12px] font-medium text-ink transition-transform active:scale-[0.97]"
                                >
                                    <Palette size={15} />
                                    <span>{accent === 'blue' ? 'Blue' : 'Ink'}</span>
                                </button>
                            </div>
                            <div className="truncate text-[12px] font-medium text-ink-secondary">{auth.user?.name ?? 'Admin'}</div>
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                className="focus-ring flex h-10 w-full cursor-pointer items-center justify-center gap-2 rounded-[12px] border border-hairline bg-surface-secondary px-4 text-[13px] font-medium text-ink transition-transform hover:bg-surface-hover active:scale-[0.97]"
                            >
                                <SignOut size={16} />
                                <span>Keluar</span>
                            </button>
                        </div>
                    </aside>
                </div>
            )}

            {/* Desktop Workspace Shell */}
            <div className="mx-auto flex w-full max-w-[1520px] items-start gap-5 px-3.5 py-3.5 md:px-5 md:py-4">
                <aside
                    aria-label="Sidebar navigasi"
                    className={cn(
                        'vibrancy sticky top-4 hidden h-[calc(100dvh-32px)] shrink-0 flex-col justify-between overflow-y-auto rounded-[var(--radius-card)] border border-hairline p-3.5 shadow-[var(--shadow-card)] transition-[width] duration-200 ease-out md:flex',
                        collapsed ? 'w-[74px]' : 'w-[252px]',
                    )}
                >
                    <div className="flex flex-col gap-5">
                        {/* Brand + Collapse Button */}
                        <div className={cn('flex items-center', collapsed ? 'flex-col gap-2.5' : 'justify-between gap-2')}>
                            <Link
                                href="/dashboard"
                                className={cn('focus-ring flex items-center gap-2.5 overflow-hidden rounded-[12px]', collapsed && 'justify-center')}
                                title="Reda Printing"
                            >
                                <img
                                    src="/images/reda-logo.png"
                                    alt="Logo Reda Printing"
                                    className="h-9 w-9 shrink-0 rounded-full border border-hairline bg-white object-contain"
                                    width={36}
                                    height={36}
                                />
                                {!collapsed && (
                                    <div className="min-w-0">
                                        <div className="truncate text-[15px] leading-tight font-semibold tracking-[-0.02em] text-ink">
                                            Reda Printing
                                        </div>
                                        <div className="truncate text-[12px] text-ink-tertiary">Administrasi</div>
                                    </div>
                                )}
                            </Link>

                            <button
                                type="button"
                                onClick={() => setCollapsed((prev) => !prev)}
                                aria-label={collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
                                aria-expanded={!collapsed}
                                title={collapsed ? 'Perluas sidebar' : 'Ciutkan sidebar'}
                                className="focus-ring inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-[10px] text-ink-secondary transition-colors hover:bg-surface-hover hover:text-ink active:scale-[0.96]"
                            >
                                <SidebarSimple size={18} weight={collapsed ? 'regular' : 'fill'} />
                            </button>
                        </div>

                        {/* Navigation */}
                        {renderNavList(collapsed, 'desktop')}
                    </div>

                    {/* Bottom Controls */}
                    <div className="mt-4 flex flex-col gap-3 border-t border-hairline pt-3.5">
                        {onSegmentChange &&
                            (collapsed ? (
                                <button
                                    type="button"
                                    onClick={() => onSegmentChange(segment === 'broker' ? 'real' : 'broker')}
                                    title={`Segmen: ${segment === 'broker' ? 'Broker' : 'Terima Jadi'} (klik untuk ganti)`}
                                    aria-label="Ganti segmen customer"
                                    className="focus-ring mx-auto flex h-9 w-9 cursor-pointer items-center justify-center rounded-[10px] border border-hairline bg-surface-secondary text-[11px] font-semibold text-ink transition-transform hover:bg-surface-hover active:scale-[0.96]"
                                >
                                    {segment === 'broker' ? 'BR' : 'TJ'}
                                </button>
                            ) : (
                                <div>
                                    <div className="mb-1.5 text-[11px] font-medium tracking-[0.04em] text-ink-tertiary uppercase">Segmen</div>
                                    <SegmentedControl
                                        size="sm"
                                        aria-label="Segmen customer"
                                        className="grid w-full grid-cols-2"
                                        value={segment}
                                        onValueChange={onSegmentChange}
                                        options={[
                                            { value: 'broker', label: 'Broker' },
                                            { value: 'real', label: 'Terima Jadi' },
                                        ]}
                                    />
                                    <p className="mt-1.5 text-[11.5px] leading-snug text-ink-tertiary">
                                        {segment === 'broker'
                                            ? 'Invoice rincian bahan & jasa.'
                                            : 'HPP internal; invoice produk jadi.'}
                                    </p>
                                </div>
                            ))}

                        {/* Theme & Accent Swappers */}
                        <div className={cn('flex items-center gap-1.5', collapsed && 'flex-col')}>
                            <button
                                type="button"
                                onClick={toggleTheme}
                                title={theme === 'light' ? 'Ganti ke Dark Mode' : 'Ganti ke Light Mode'}
                                aria-label="Toggle tema gelap/terang"
                                className={cn(
                                    'focus-ring inline-flex h-8 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-hairline bg-surface-secondary/80 text-[12px] font-medium text-ink-secondary transition-colors hover:text-ink active:scale-[0.97]',
                                    collapsed ? 'w-9' : 'flex-1 px-2.5',
                                )}
                            >
                                {theme === 'light' ? <Moon size={15} /> : <Sun size={15} />}
                                {!collapsed && <span>{theme === 'light' ? 'Dark' : 'Light'}</span>}
                            </button>
                            <button
                                type="button"
                                onClick={toggleAccent}
                                title={`Aksen: ${accent === 'blue' ? 'Apple Blue' : 'Editorial Ink'} (klik untuk ganti)`}
                                aria-label="Toggle aksen warna"
                                className={cn(
                                    'focus-ring inline-flex h-8 cursor-pointer items-center justify-center gap-1.5 rounded-[10px] border border-hairline bg-surface-secondary/80 text-[12px] font-medium text-ink-secondary transition-colors hover:text-ink active:scale-[0.97]',
                                    collapsed ? 'w-9' : 'flex-1 px-2.5',
                                )}
                            >
                                <span
                                    className={cn(
                                        'h-2.5 w-2.5 rounded-full',
                                        accent === 'blue' ? 'bg-[#0071e3]' : 'bg-ink',
                                    )}
                                />
                                {!collapsed && <span>{accent === 'blue' ? 'Blue' : 'Ink'}</span>}
                            </button>
                        </div>

                        {/* User & Logout */}
                        <div className={cn('flex items-center', collapsed ? 'justify-center' : 'justify-between gap-2')}>
                            {!collapsed && (
                                <div className="min-w-0">
                                    <div className="truncate text-[13px] font-semibold text-ink">{auth.user?.name ?? 'Admin'}</div>
                                    <div className="truncate text-[11.5px] text-ink-tertiary">{auth.user?.email ?? ''}</div>
                                </div>
                            )}
                            <button
                                type="button"
                                onClick={() => router.post('/logout')}
                                title={`Keluar (${auth.user?.name ?? 'Admin'})`}
                                aria-label="Keluar"
                                className="focus-ring inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-[10px] border border-hairline bg-surface-secondary text-ink-secondary transition-colors hover:text-ink active:scale-[0.96]"
                            >
                                <SignOut size={16} />
                            </button>
                        </div>
                    </div>
                </aside>

                <main className="min-w-0 flex-1 pt-1 pb-16 md:px-1">{children}</main>
            </div>
        </div>
    );
}
