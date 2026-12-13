import {
    Badge,
    Button,
    Card,
    CardInset,
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    Input,
    NumericInput,
    SegmentedControl,
    Select,
    toast,
} from '@/components/design-core';
import BentoLayout, { type Segment } from '@/layouts/bento-layout';
import { Head, Link, router } from '@inertiajs/react';
import { DotsThree, FileText, MagnifyingGlass, Plus, Trash, Wallet, WhatsappLogo } from '@phosphor-icons/react';
import { useState } from 'react';

interface JobRow {
    id: number;
    job_no: string;
    segment: Segment;
    customer_name: string;
    customer_phone: string;
    title: string;
    order_type: string;
    deadline_iso: string;
    due_date_iso: string;
    print_completed_iso: string;
    production_status: string;
    total: number;
    paid: number;
    remaining: number;
    margin: number;
    has_spk: boolean;
    has_invoice: boolean;
    is_late: boolean;
}

interface AccountOption {
    id: number;
    code: string;
    name: string;
}

interface Props {
    segment: Segment;
    filter: 'aktif' | 'telat' | 'belum' | 'semua';
    search: string;
    todayIso: string;
    orders: JobRow[];
    statuses: string[];
    accounts: AccountOption[];
}

function formatRp(n: number): string {
    return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
}

function formatDateId(iso: string): string {
    if (!iso) return 'Belum diatur';
    return new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Jakarta' }).format(
        new Date(`${iso}T12:00:00+07:00`),
    );
}

function reminderWaUrl(order: JobRow): string | null {
    if (order.production_status === 'Batal' || !(order.total > 0 && order.remaining > 0)) return null;
    let phone = order.customer_phone.trim().replace(/\D/g, '');
    if (!phone) return null;
    if (phone.startsWith('00')) phone = phone.slice(2);
    if (phone.startsWith('0')) phone = '62' + phone.slice(1);
    else if (phone.startsWith('8')) phone = '62' + phone;
    if (phone.length < 9 || phone.length > 15) return null;
    const msg =
        `Halo ${order.customer_name}, saya izin mengingatkan terkait pembayaran pesanan ${order.title}.\n\n` +
        `No. invoice: ${order.job_no}\nSisa pembayaran: ${formatRp(order.remaining)}` +
        (order.due_date_iso ? `\nJatuh tempo: ${formatDateId(order.due_date_iso)}` : '') +
        `\n\nJika sudah melakukan pembayaran, mohon kirimkan bukti transfer melalui chat ini ya. Terima kasih.\n\nReda Printing`;
    return `https://wa.me/${phone}?text=${encodeURIComponent(msg)}`;
}

export default function JobsIndex({ segment, filter, search, todayIso, orders, statuses, accounts }: Props) {
    const [q, setQ] = useState(search);
    const [payJobId, setPayJobId] = useState<number | null>(null);
    const [menuJobId, setMenuJobId] = useState<number | null>(null);
    const [payAmount, setPayAmount] = useState('');
    const [payAccountId, setPayAccountId] = useState<string>(accounts[0] ? String(accounts[0].id) : '');
    const [payDate, setPayDate] = useState(todayIso);
    const [payMethod, setPayMethod] = useState('Transfer');
    const [payNotes, setPayNotes] = useState('');
    const [confirmDup, setConfirmDup] = useState(false);
    const [busy, setBusy] = useState(false);
    const [confirmDialog, setConfirmDialog] = useState<{ kind: 'invoice' | 'job'; order: JobRow } | null>(null);

    function reload(next: { segment?: Segment; filter?: string; q?: string }) {
        router.get(
            '/jobs',
            { segment: next.segment ?? segment, filter: next.filter ?? filter, q: next.q ?? q },
            { preserveState: true, preserveScroll: true },
        );
    }

    function submitPayment(order: JobRow) {
        const amt = Math.round(Number(payAmount));
        if (!amt || amt <= 0) return toast.error('Masukkan nominal pembayaran lebih dari 0.');
        if (!payAccountId) return toast.error('Pilih kas/rekening penerima pembayaran.');
        setBusy(true);
        router.post(
            `/jobs/${order.id}/payments`,
            {
                amount: amt,
                account_id: Number(payAccountId),
                payment_date: payDate,
                method: payMethod,
                notes: payNotes,
                request_id: `pay-${order.id}-${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
                confirm_duplicate: confirmDup,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(`Pembayaran ${formatRp(amt)} untuk ${order.job_no} tercatat.`);
                    setPayJobId(null);
                    setPayAmount('');
                    setPayNotes('');
                    setConfirmDup(false);
                },
                onError: (errors) => {
                    const msg = Object.values(errors)[0] || 'Gagal menyimpan pembayaran.';
                    toast.error(msg);
                },
                onFinish: () => setBusy(false),
            },
        );
    }

    function updateStatus(order: JobRow, status: string) {
        router.patch(
            `/jobs/${order.id}/status`,
            { production_status: status },
            {
                preserveScroll: true,
                onSuccess: () => toast.success(`Status ${order.job_no} → ${status}`),
                onError: () => toast.error('Gagal mengubah status produksi.'),
            },
        );
    }

    function executeConfirmAction() {
        if (!confirmDialog || busy) return;
        const { kind, order } = confirmDialog;
        setBusy(true);
        if (kind === 'invoice') {
            router.delete(`/invoices/${order.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(`Invoice ${order.job_no} direset.`);
                    setConfirmDialog(null);
                },
                onError: (errors) => toast.error(Object.values(errors)[0] || 'Gagal menghapus invoice.'),
                onFinish: () => setBusy(false),
            });
            return;
        }
        router.delete(`/jobs/${order.id}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`Job ${order.job_no} dihapus.`);
                setConfirmDialog(null);
            },
            onError: (errors) => toast.error(Object.values(errors)[0] || 'Gagal menghapus job.'),
            onFinish: () => setBusy(false),
        });
    }

    return (
        <BentoLayout activeTab="daftar" segment={segment} onSegmentChange={(next) => reload({ segment: next })}>
            <Head title="Daftar Job" />

            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-[28px] leading-[1.15] font-semibold tracking-[-0.03em] text-ink">Daftar Job</h1>
                    <p className="mt-1 text-[14px] text-ink-secondary">
                        Cari pesanan, ubah status produksi, catat pembayaran, atau cetak PDF.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Link href={`/invoices?segment=${segment}&new=1`}>
                        <Button variant="secondary" pill>
                            <Plus size={15} weight="bold" />
                            <span>Invoice Baru</span>
                        </Button>
                    </Link>
                    <Link href={`/spk?segment=${segment}`}>
                        <Button variant="primary" pill>
                            <Plus size={15} weight="bold" />
                            <span>SPK Baru</span>
                        </Button>
                    </Link>
                </div>
            </div>

            {/* Filter & Search Bar */}
            <Card className="mb-5 p-4">
                <div className="flex flex-wrap items-center justify-between gap-3">
                    <SegmentedControl
                        aria-label="Filter daftar job"
                        value={filter}
                        onValueChange={(next) => reload({ filter: next })}
                        options={[
                            { value: 'aktif', label: 'Berjalan' },
                            { value: 'telat', label: 'Telat' },
                            { value: 'belum', label: 'Belum lunas' },
                            { value: 'semua', label: 'Semua' },
                        ]}
                    />

                    <form
                        onSubmit={(e) => {
                            e.preventDefault();
                            reload({ q });
                        }}
                        className="flex min-w-[260px] flex-1 items-center gap-2 sm:max-w-md"
                    >
                        <div className="relative flex-1">
                            <MagnifyingGlass size={16} className="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-ink-tertiary" />
                            <Input
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder="Cari no. job, customer, judul..."
                                className="pl-9"
                            />
                        </div>
                        <Button type="submit" variant="secondary">
                            Cari
                        </Button>
                    </form>
                </div>
            </Card>

            {/* Job List */}
            {orders.length === 0 ? (
                <Card className="p-10 text-center">
                    <div className="text-[15px] font-semibold text-ink">Belum ada job pada filter ini</div>
                    <p className="mt-1 text-[13.5px] text-ink-tertiary">
                        Coba ubah kata kunci pencarian, pindah filter, atau buat SPK baru.
                    </p>
                </Card>
            ) : (
                <div className="flex flex-col gap-3.5">
                    {orders.map((order) => {
                        const waUrl = reminderWaUrl(order);
                        const isPaidOff = order.total > 0 && order.remaining <= 0;
                        const isUnpaid = order.total > 0 && order.remaining > 0;

                        return (
                            <Card key={order.id} className="p-5">
                                <div className="flex flex-wrap items-start justify-between gap-4">
                                    <div className="min-w-0 flex-1">
                                        <div className="flex flex-wrap items-center gap-2">
                                            <span className="font-mono text-[13px] font-semibold text-ink tabular-nums">{order.job_no}</span>
                                            <Badge tone="neutral">{order.order_type}</Badge>
                                            {order.is_late && <Badge tone="danger" dot>Lewat deadline</Badge>}
                                            {isPaidOff && <Badge tone="success" dot>Lunas</Badge>}
                                            {isUnpaid && <Badge tone="warning" dot>Belum lunas</Badge>}
                                        </div>

                                        <div className="mt-2 text-[17px] font-semibold tracking-[-0.02em] text-ink">
                                            {order.customer_name}
                                        </div>
                                        <div className="text-[14px] text-ink-secondary">{order.title}</div>

                                        <div className="mt-3 flex flex-wrap gap-x-6 gap-y-2 text-[12.5px] text-ink-tertiary">
                                            <div>
                                                Deadline: <strong className="font-medium text-ink tabular-nums">{formatDateId(order.deadline_iso)}</strong>
                                            </div>
                                            {order.due_date_iso && (
                                                <div>
                                                    Jatuh tempo: <strong className="font-medium text-ink tabular-nums">{formatDateId(order.due_date_iso)}</strong>
                                                </div>
                                            )}
                                            {order.total > 0 && (
                                                <>
                                                    <div>
                                                        Total: <strong className="font-medium text-ink tabular-nums">{formatRp(order.total)}</strong>
                                                    </div>
                                                    <div>
                                                        Dibayar: <strong className="font-medium text-success tabular-nums">{formatRp(order.paid)}</strong>
                                                    </div>
                                                    <div>
                                                        Sisa:{' '}
                                                        <strong className={`font-semibold tabular-nums ${order.remaining > 0 ? 'text-danger' : 'text-ink'}`}>
                                                            {formatRp(order.remaining)}
                                                        </strong>
                                                    </div>
                                                </>
                                            )}
                                        </div>
                                    </div>

                                    {/* Production status select */}
                                    <div className="flex items-center gap-2">
                                        <Select
                                            aria-label={`Status produksi ${order.job_no}`}
                                            value={order.production_status}
                                            onChange={(e) => updateStatus(order, e.target.value)}
                                            className="h-9 w-auto min-w-[140px] text-[13px]"
                                        >
                                            {statuses.map((s) => (
                                                <option key={s} value={s}>
                                                    {s}
                                                </option>
                                            ))}
                                        </Select>
                                    </div>
                                </div>

                                {/* Action Row */}
                                <div className="mt-4 flex flex-wrap items-center gap-2 border-t border-hairline pt-3.5">
                                    {order.total > 0 && order.remaining > 0 && (
                                        <Button
                                            size="sm"
                                            pill
                                            variant="primary"
                                            onClick={() => {
                                                setPayJobId(payJobId === order.id ? null : order.id);
                                                setPayAmount(String(order.remaining));
                                                setConfirmDup(false);
                                            }}
                                        >
                                            <Wallet size={14} weight="fill" />
                                            <span>Catat Bayar</span>
                                        </Button>
                                    )}

                                    <Link href={`/spk/${order.id}`}>
                                        <Button size="sm" pill variant="secondary">
                                            Edit SPK
                                        </Button>
                                    </Link>

                                    <Link href={`/invoices/${order.id}`}>
                                        <Button size="sm" pill variant="secondary">
                                            {order.has_invoice ? 'Edit Invoice' : 'Buat Invoice'}
                                        </Button>
                                    </Link>

                                    {order.has_spk && (
                                        <a href={`/jobs/${order.id}/pdf/spk`} target="_blank" rel="noreferrer">
                                            <Button size="sm" pill variant="tinted">
                                                <FileText size={14} />
                                                <span>PDF SPK</span>
                                            </Button>
                                        </a>
                                    )}

                                    {order.has_invoice && (
                                        <a href={`/jobs/${order.id}/pdf/invoice`} target="_blank" rel="noreferrer">
                                            <Button size="sm" pill variant="tinted">
                                                <FileText size={14} />
                                                <span>PDF Invoice</span>
                                            </Button>
                                        </a>
                                    )}

                                    {waUrl && (
                                        <a
                                            href={waUrl}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="focus-ring inline-flex h-8 items-center gap-1.5 rounded-full bg-success-soft px-3 text-[13px] font-medium text-success transition-transform hover:opacity-90 active:scale-[0.97]"
                                        >
                                            <WhatsappLogo size={15} weight="fill" />
                                            <span>Reminder WA</span>
                                        </a>
                                    )}

                                    <div className="relative ml-auto">
                                        <Button
                                            size="icon"
                                            variant="ghost"
                                            onClick={() => setMenuJobId(menuJobId === order.id ? null : order.id)}
                                            aria-label="Tindakan lainnya"
                                        >
                                            <DotsThree size={20} weight="bold" />
                                        </Button>
                                        {menuJobId === order.id && (
                                            <div className="vibrancy absolute right-0 z-20 mt-1.5 w-48 rounded-[16px] border border-hairline p-1.5 shadow-[var(--shadow-popover)]">
                                                {order.has_invoice && (
                                                    <button
                                                        type="button"
                                                        onClick={() => {
                                                            setMenuJobId(null);
                                                            setConfirmDialog({ kind: 'invoice', order });
                                                        }}
                                                        className="flex w-full cursor-pointer items-center gap-2 rounded-[10px] px-3 py-2 text-left text-[13px] font-medium text-danger transition-colors hover:bg-danger-soft"
                                                    >
                                                        <Trash size={15} />
                                                        <span>Hapus Invoice</span>
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    onClick={() => {
                                                        setMenuJobId(null);
                                                        setConfirmDialog({ kind: 'job', order });
                                                    }}
                                                    className="flex w-full cursor-pointer items-center gap-2 rounded-[10px] px-3 py-2 text-left text-[13px] font-medium text-danger transition-colors hover:bg-danger-soft"
                                                >
                                                    <Trash size={15} />
                                                    <span>Hapus Job</span>
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                </div>

                                {/* Inline Quick Payment Drawer */}
                                {payJobId === order.id && (
                                    <CardInset className="mt-4">
                                        <div className="mb-3 text-[14px] font-semibold text-ink">Catat Pembayaran · {order.job_no}</div>
                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                            <label className="flex flex-col gap-1">
                                                <span className="text-[12px] font-medium text-ink-secondary">Nominal (Rp)</span>
                                                <NumericInput
                                                    value={payAmount}
                                                    onValueChange={(val) => setPayAmount(val > 0 ? String(val) : '')}
                                                />
                                            </label>
                                            <label className="flex flex-col gap-1">
                                                <span className="text-[12px] font-medium text-ink-secondary">Masuk ke Kas/Rekening</span>
                                                <Select value={payAccountId} onChange={(e) => setPayAccountId(e.target.value)}>
                                                    {accounts.map((acc) => (
                                                        <option key={acc.id} value={acc.id}>
                                                            {acc.name}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </label>
                                            <label className="flex flex-col gap-1">
                                                <span className="text-[12px] font-medium text-ink-secondary">Tanggal</span>
                                                <Input type="date" value={payDate} onChange={(e) => setPayDate(e.target.value)} />
                                            </label>
                                            <label className="flex flex-col gap-1">
                                                <span className="text-[12px] font-medium text-ink-secondary">Metode</span>
                                                <Input value={payMethod} onChange={(e) => setPayMethod(e.target.value)} />
                                            </label>
                                        </div>
                                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3">
                                            <Input
                                                value={payNotes}
                                                onChange={(e) => setPayNotes(e.target.value)}
                                                placeholder="Catatan pembayaran (opsional)"
                                                className="min-w-[220px] flex-1"
                                            />
                                            <label className="flex items-center gap-2 text-[12.5px] text-ink-secondary">
                                                <input
                                                    type="checkbox"
                                                    checked={confirmDup}
                                                    onChange={(e) => setConfirmDup(e.target.checked)}
                                                    className="h-4 w-4 rounded accent-[var(--accent)]"
                                                />
                                                <span>Izinkan nominal sama hari ini</span>
                                            </label>
                                            <div className="flex gap-2">
                                                <Button size="sm" pill variant="secondary" onClick={() => setPayJobId(null)}>
                                                    Batal
                                                </Button>
                                                <Button size="sm" pill variant="primary" disabled={busy} onClick={() => submitPayment(order)}>
                                                    {busy ? 'Menyimpan...' : 'Simpan Pembayaran'}
                                                </Button>
                                            </div>
                                        </div>
                                    </CardInset>
                                )}
                            </Card>
                        );
                    })}
                </div>
            )}

            {/* Base UI Confirm Dialog */}
            <Dialog open={confirmDialog !== null} onOpenChange={(open) => !open && !busy && setConfirmDialog(null)}>
                <DialogContent>
                    <DialogTitle>
                        {confirmDialog?.kind === 'invoice' ? 'Reset Rincian Invoice?' : 'Hapus Job Permanen?'}
                    </DialogTitle>
                    <DialogDescription>
                        {confirmDialog?.kind === 'invoice'
                            ? `Hapus rincian invoice ${confirmDialog.order.job_no}? Data SPK dan riwayat pembayaran tetap aman.`
                            : confirmDialog
                              ? `Hapus permanen job ${confirmDialog.order.job_no} (${confirmDialog.order.title})? Tindakan ini tidak bisa dibatalkan.`
                              : ''}
                    </DialogDescription>
                    <DialogFooter>
                        <Button variant="secondary" pill disabled={busy} onClick={() => setConfirmDialog(null)}>
                            Batal
                        </Button>
                        <Button variant="destructive" pill disabled={busy} onClick={executeConfirmAction}>
                            {busy ? 'Memproses...' : confirmDialog?.kind === 'invoice' ? 'Ya, Reset Invoice' : 'Ya, Hapus Job'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </BentoLayout>
    );
}
