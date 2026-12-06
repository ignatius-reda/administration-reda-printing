import {
    Badge,
    BentoCell,
    Button,
    Card,
    CardInset,
    ChartTooltip,
    SegmentedControl,
    Sparkline,
} from '@/components/design-core';
import BentoLayout, { type Segment } from '@/layouts/bento-layout';
import { Head, router } from '@inertiajs/react';
import { ArrowRight, ClipboardText, Plus } from '@phosphor-icons/react';
import { Area, AreaChart, CartesianGrid, ResponsiveContainer, Tooltip, XAxis, YAxis } from 'recharts';

type Period = 'day' | 'week' | 'month';

interface TrendBin {
    from: string;
    to: string;
    label: string;
    invoice: number;
    expense: number;
}

interface AttentionAction {
    type: 'production' | 'payment';
    date: string;
}

interface AttentionItem {
    id: number;
    job_no: string;
    customer_name: string;
    title: string;
    production_status: string;
    remaining: number;
    rank: 0 | 1 | 2;
    priority_date: string;
    actions: AttentionAction[];
}

interface DashboardProps {
    segment: Segment;
    period: Period;
    todayIso: string;
    kpis: {
        activeCount: number;
        lateCount: number;
        unpaidTotal: number;
        unpaidCount: number;
    };
    trend: TrendBin[];
    attentionQueue: AttentionItem[];
}

function formatRp(n: number): string {
    return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
}

function formatShortRp(n: number): string {
    if (n >= 1e9) return `Rp ${(n / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 1 })} M`;
    if (n >= 1e6) return `Rp ${(n / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
    if (n >= 1e3) return `Rp ${(n / 1e3).toLocaleString('id-ID', { maximumFractionDigits: 1 })} rb`;
    return `Rp ${n}`;
}

function formatDateId(iso: string): string {
    if (!iso) return 'Belum ada tanggal';
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        timeZone: 'Asia/Jakarta',
    }).format(new Date(`${iso}T12:00:00+07:00`));
}

function dateState(iso: string, todayIso: string): { label: string; tone: 'neutral' | 'warning' | 'danger' } {
    if (!iso) return { label: 'Belum diatur', tone: 'warning' };
    if (iso < todayIso) return { label: 'Terlambat', tone: 'danger' };
    if (iso === todayIso) return { label: 'Hari ini', tone: 'warning' };
    return { label: 'Akan datang', tone: 'neutral' };
}

export default function Dashboard({ segment, period, todayIso, kpis, trend, attentionQueue }: DashboardProps) {
    const totalInvoice = trend.reduce((sum, bin) => sum + bin.invoice, 0);
    const totalExpense = trend.reduce((sum, bin) => sum + bin.expense, 0);
    const totalOps = Math.max(kpis.activeCount, kpis.lateCount, 1);
    const latePct = Math.min(100, Math.round((kpis.lateCount / totalOps) * 100));
    const invoiceSeries = trend.map((b) => b.invoice);

    function reloadWith(next: { segment?: Segment; period?: Period }) {
        router.get(
            '/dashboard',
            {
                segment: next.segment ?? segment,
                period: next.period ?? period,
            },
            { preserveState: true, preserveScroll: true },
        );
    }

    return (
        <BentoLayout activeTab="ringkasan" segment={segment} onSegmentChange={(next) => reloadWith({ segment: next })}>
            <Head title="Ringkasan Operasional" />

            {/* Editorial Masthead */}
            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-[28px] leading-[1.15] font-semibold tracking-[-0.03em] text-ink">
                        Ringkasan Operasional
                    </h1>
                    <p className="mt-1 text-[14px] text-ink-secondary">
                        Pantau nilai invoice, pengeluaran kas, piutang, dan antrean produksi yang butuh tindakan segera.
                    </p>
                </div>

                <div className="flex flex-wrap items-center gap-2">
                    <Button variant="primary" pill onClick={() => router.get(`/spk?segment=${segment}`)}>
                        <Plus size={15} weight="bold" />
                        <span>SPK Baru</span>
                    </Button>
                    <Button variant="secondary" pill onClick={() => router.get(`/jobs?segment=${segment}`)}>
                        <ClipboardText size={15} />
                        <span>Daftar Job</span>
                    </Button>
                </div>
            </div>

            {/* Asymmetric Bento Row */}
            <div className="mb-5 grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1.55fr)_minmax(310px,1fr)]">
                {/* Left: Analytics Chart Card */}
                <Card className="flex min-w-0 flex-col justify-between p-5 sm:p-6">
                    <div className="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <div className="text-[13px] font-medium text-ink-tertiary">Tren Invoice &amp; Pengeluaran</div>
                            <div className="mt-1.5 flex flex-wrap items-center gap-3">
                                <span className="text-[30px] leading-tight font-semibold tracking-[-0.03em] text-ink tabular-nums">
                                    {formatRp(totalInvoice)}
                                </span>
                                {invoiceSeries.length >= 2 && <Sparkline data={invoiceSeries} stroke="var(--accent)" />}
                            </div>
                            <div className="mt-1.5 flex flex-wrap items-center gap-2 text-[12.5px] text-ink-tertiary">
                                <Badge tone="neutral" className="tabular-nums">
                                    Keluar {formatShortRp(totalExpense)}
                                </Badge>
                                <span>Seluruh segmen · Nilai invoice belum tentu dibayar.</span>
                            </div>
                        </div>

                        <SegmentedControl
                            size="sm"
                            aria-label="Pilih periode tren"
                            value={period}
                            onValueChange={(next) => reloadWith({ period: next })}
                            options={[
                                { value: 'day', label: 'Harian' },
                                { value: 'week', label: 'Mingguan' },
                                { value: 'month', label: 'Bulanan' },
                            ]}
                        />
                    </div>

                    <div className="mt-4 mb-2 flex flex-wrap gap-4 text-[12px] font-medium text-ink-secondary">
                        <span className="inline-flex items-center gap-1.5">
                            <span className="h-2.5 w-2.5 rounded-full bg-accent" /> Nilai invoice
                        </span>
                        <span className="inline-flex items-center gap-1.5">
                            <span className="h-2.5 w-2.5 rounded-full bg-ink-tertiary" /> Pengeluaran kas
                        </span>
                    </div>

                    <div className="h-[244px] w-full min-w-0">
                        {trend.length === 0 || (totalInvoice === 0 && totalExpense === 0) ? (
                            <CardInset className="flex h-full items-center justify-center border-dashed text-center text-[13.5px] text-ink-tertiary">
                                Belum ada nilai invoice atau pengeluaran pada periode ini.
                            </CardInset>
                        ) : (
                            <ResponsiveContainer width="100%" height="100%">
                                <AreaChart data={trend} margin={{ top: 8, right: 16, left: 0, bottom: 0 }}>
                                    <defs>
                                        <linearGradient id="v1InvoiceFill" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stopColor="var(--accent)" stopOpacity={0.22} />
                                            <stop offset="100%" stopColor="var(--accent)" stopOpacity={0.0} />
                                        </linearGradient>
                                        <linearGradient id="v1ExpenseFill" x1="0" y1="0" x2="0" y2="1">
                                            <stop offset="0%" stopColor="var(--text-tertiary)" stopOpacity={0.14} />
                                            <stop offset="100%" stopColor="var(--text-tertiary)" stopOpacity={0.0} />
                                        </linearGradient>
                                    </defs>
                                    <CartesianGrid strokeDasharray="3 3" vertical={false} stroke="var(--border-hairline)" />
                                    <XAxis
                                        dataKey="label"
                                        tickLine={false}
                                        axisLine={false}
                                        tick={{ fill: 'var(--text-tertiary)', fontSize: 12, fontWeight: 500 }}
                                    />
                                    <YAxis
                                        tickFormatter={(v) => formatShortRp(Number(v))}
                                        tickLine={false}
                                        axisLine={false}
                                        width={74}
                                        tick={{ fill: 'var(--text-tertiary)', fontSize: 11, fontWeight: 500 }}
                                    />
                                    <Tooltip
                                        cursor={{ stroke: 'var(--border-strong)', strokeWidth: 1 }}
                                        content={({ active, label, payload }) => (
                                            <ChartTooltip
                                                active={active}
                                                label={label}
                                                payload={payload?.map(({ name, value, color, dataKey }) => ({
                                                    name,
                                                    value: typeof value === 'number' || typeof value === 'string' ? value : undefined,
                                                    color,
                                                    dataKey: typeof dataKey === 'string' || typeof dataKey === 'number' ? dataKey : undefined,
                                                }))}
                                                formatter={(v) => formatRp(Number(v))}
                                            />
                                        )}
                                    />
                                    <Area
                                        type="monotone"
                                        dataKey="invoice"
                                        name="Nilai invoice"
                                        stroke="var(--accent)"
                                        strokeWidth={2.25}
                                        fill="url(#v1InvoiceFill)"
                                        activeDot={{
                                            r: 4,
                                            fill: 'var(--accent)',
                                            stroke: 'var(--bg-surface)',
                                            strokeWidth: 2,
                                        }}
                                    />
                                    <Area
                                        type="monotone"
                                        dataKey="expense"
                                        name="Pengeluaran kas"
                                        stroke="var(--text-tertiary)"
                                        strokeWidth={2}
                                        fill="url(#v1ExpenseFill)"
                                        activeDot={{
                                            r: 4,
                                            fill: 'var(--text-tertiary)',
                                            stroke: 'var(--bg-surface)',
                                            strokeWidth: 2,
                                        }}
                                    />
                                </AreaChart>
                            </ResponsiveContainer>
                        )}
                    </div>

                    <details className="mt-3 text-[12.5px] text-ink-secondary">
                        <summary className="cursor-pointer font-medium text-ink">Lihat angka per periode</summary>
                        <div className="mt-2 overflow-x-auto">
                            <table className="w-full border-collapse tabular-nums">
                                <thead>
                                    <tr className="border-b border-hairline text-left text-ink-tertiary">
                                        <th className="py-1.5 font-medium">Periode</th>
                                        <th className="py-1.5 text-right font-medium">Nilai invoice</th>
                                        <th className="py-1.5 text-right font-medium">Pengeluaran</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {trend.map((row) => (
                                        <tr key={row.from} className="border-b border-hairline">
                                            <td className="py-1.5 text-ink">{row.label}</td>
                                            <td className="py-1.5 text-right text-ink">{formatRp(row.invoice)}</td>
                                            <td className="py-1.5 text-right text-ink-secondary">{formatRp(row.expense)}</td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </details>
                </Card>

                {/* Right Column: Production Status + Contrast Spotlight */}
                <div className="flex min-w-0 flex-col gap-4">
                    <Card className="p-5 sm:p-6">
                        <div className="mb-4 flex items-center justify-between gap-2">
                            <h2 className="text-[14px] font-semibold tracking-[-0.015em] text-ink">Status Produksi</h2>
                            <Badge tone={kpis.lateCount > 0 ? 'danger' : 'success'} dot>
                                {kpis.lateCount > 0 ? `${kpis.lateCount} terlambat` : 'Terkendali'}
                            </Badge>
                        </div>

                        <div className="mb-4 grid grid-cols-2 gap-3">
                            <CardInset className="p-3.5">
                                <div className="text-[28px] leading-none font-semibold tracking-[-0.03em] text-ink tabular-nums">
                                    {kpis.activeCount}
                                </div>
                                <div className="mt-1.5 text-[12px] font-medium text-ink-tertiary">Job berjalan</div>
                            </CardInset>
                            <CardInset className="p-3.5">
                                <div className="text-[28px] leading-none font-semibold tracking-[-0.03em] text-danger tabular-nums">
                                    {kpis.lateCount}
                                </div>
                                <div className="mt-1.5 text-[12px] font-medium text-ink-tertiary">Lewat deadline</div>
                            </CardInset>
                        </div>

                        <div className="flex h-2.5 gap-1 overflow-hidden rounded-full bg-surface-secondary" aria-hidden="true">
                            <span className="h-full rounded-full bg-success transition-all" style={{ width: `${100 - latePct}%` }} />
                            <span className="h-full rounded-full bg-danger transition-all" style={{ width: `${latePct}%` }} />
                        </div>
                        <div className="mt-1.5 flex justify-between text-[12px] text-ink-tertiary">
                            <span>Tepat waktu</span>
                            <span>Lewat deadline</span>
                        </div>
                    </Card>

                    <BentoCell surface="contrast" className="flex-1 p-5 sm:p-6">
                        <div className="flex items-center justify-between gap-2 text-[13px] font-medium opacity-75">
                            <span>Belum Dibayar Customer</span>
                            <span className="h-2 w-2 rounded-full bg-accent" aria-hidden="true" />
                        </div>
                        <div className="my-2.5 text-[32px] leading-tight font-semibold tracking-[-0.03em] tabular-nums">
                            {formatRp(kpis.unpaidTotal)}
                        </div>
                        <p className="text-[13px] leading-relaxed opacity-75">
                            {kpis.unpaidCount > 0
                                ? `${kpis.unpaidCount} job masih memiliki sisa tagihan (${segment === 'real' ? 'Terima Jadi' : 'Broker'}).`
                                : 'Semua tagihan pada segmen ini sudah lunas.'}
                        </p>
                        <div className="mt-5">
                            <button
                                type="button"
                                onClick={() => router.get(`/jobs?segment=${segment}&filter=belum`)}
                                className="focus-ring inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full bg-canvas px-4 text-[13px] font-medium text-ink transition-transform hover:opacity-90 active:scale-[0.97]"
                            >
                                <span>Lihat Belum Lunas</span>
                                <ArrowRight size={14} weight="bold" />
                            </button>
                        </div>
                    </BentoCell>
                </div>
            </div>

            {/* Bottom Section: Attention Queue */}
            <Card className="p-5 sm:p-6">
                <div className="mb-4">
                    <h2 className="text-[17px] font-semibold tracking-[-0.02em] text-ink">Perlu Diperhatikan</h2>
                    <p className="mt-0.5 text-[13px] text-ink-tertiary">
                        {attentionQueue.length > 0
                            ? `${attentionQueue.length} job diurutkan menurut tanggal terdekat`
                            : 'Belum ada job yang perlu dipantau.'}
                    </p>
                </div>

                {attentionQueue.length === 0 ? (
                    <CardInset className="border-dashed py-8 text-center text-[13.5px] text-ink-tertiary">
                        Tidak ada deadline produksi atau pembayaran yang perlu ditindaklanjuti.
                    </CardInset>
                ) : (
                    <ol className="divide-y divide-hairline overflow-hidden rounded-[var(--radius-inner)] border border-hairline bg-canvas/50">
                        {attentionQueue.map((item) => (
                            <li
                                key={item.id}
                                className="grid grid-cols-1 items-center gap-4 px-4 py-4 transition-colors hover:bg-surface/70 md:grid-cols-[minmax(0,1fr)_auto]"
                            >
                                <div className="min-w-0">
                                    <div className="flex flex-wrap items-center gap-2 text-[12px]">
                                        <span className="font-mono font-semibold text-ink tabular-nums">{item.job_no}</span>
                                        <Badge tone="neutral">{item.production_status}</Badge>
                                        {item.rank === 0 && <Badge tone="danger" dot>Prioritas</Badge>}
                                    </div>
                                    <div className="mt-1.5 text-[15px] font-semibold tracking-[-0.015em] text-ink">{item.customer_name}</div>
                                    <div className="text-[13.5px] text-ink-secondary">{item.title}</div>
                                    <div className="mt-2.5 flex flex-wrap gap-x-7 gap-y-2 text-[12px]">
                                        {item.actions.map((act) => {
                                            const badge = dateState(act.date, todayIso);
                                            return (
                                                <div key={act.type} className="min-w-[165px]">
                                                    <div className="text-ink-tertiary">
                                                        {act.type === 'production' ? 'Deadline produksi' : 'Jatuh tempo pembayaran'}
                                                    </div>
                                                    <div className="mt-0.5 flex flex-wrap items-center gap-1.5">
                                                        <span className="text-[13px] font-semibold text-ink tabular-nums">
                                                            {formatDateId(act.date)}
                                                        </span>
                                                        <Badge tone={badge.tone}>{badge.label}</Badge>
                                                    </div>
                                                    {act.type === 'payment' && (
                                                        <div className="mt-0.5 font-semibold text-ink tabular-nums">
                                                            Sisa {formatRp(item.remaining)}
                                                        </div>
                                                    )}
                                                </div>
                                            );
                                        })}
                                    </div>
                                </div>

                                <div className="flex flex-wrap items-center gap-2 md:justify-end">
                                    {item.actions.map((act, idx) => (
                                        <Button
                                            key={act.type}
                                            size="sm"
                                            pill
                                            variant={idx === 0 ? 'primary' : 'secondary'}
                                            onClick={() =>
                                                act.type === 'production'
                                                    ? router.get(`/spk/${item.id}`)
                                                    : router.get(`/jobs?segment=${segment}&filter=belum&q=${encodeURIComponent(item.job_no)}`)
                                            }
                                        >
                                            {act.type === 'production' ? 'Buka SPK' : 'Catat pembayaran'}
                                        </Button>
                                    ))}
                                </div>
                            </li>
                        ))}
                    </ol>
                )}
            </Card>
        </BentoLayout>
    );
}
