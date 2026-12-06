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
    Select,
    toast,
} from '@/components/design-core';
import BentoLayout from '@/layouts/bento-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowSquareOut, DownloadSimple, Plus, Trash } from '@phosphor-icons/react';
import { useState } from 'react';

interface AccountRow {
    id: number;
    code: string;
    name: string;
    opening_balance: number | null;
    before: number | null;
    balance: number | null;
    change: number;
    is_active: boolean;
    revision: number;
}

interface EmployeeRow {
    id: number;
    name: string;
    position: string;
    base_salary: number;
    is_active: boolean;
}

interface LoanRow {
    id: number;
    name: string;
    lender: string;
    opening_balance: number;
    outstanding: number;
    installment: number;
    next_due: string;
    overdue: boolean;
    is_active: boolean;
}

interface TxRow {
    source: 'entry' | 'payment';
    id: number;
    kind: string;
    date: string;
    amount: number;
    account_id: number | null;
    account_name: string;
    target_account_name: string | null;
    description: string;
    category: string;
    supplier: string;
    job_no: string;
    employee_name: string;
    loan_name: string;
    delta: number | null;
    evidence_url: string | null;
    notes: string;
    active: boolean;
    reason: string;
}

interface WeeklyRow {
    from: string;
    to: string;
    partial: boolean;
    customer: number;
    loanDraw: number;
    otherIn: number;
    operational: number;
    debt: number;
    adjustment: number;
}

interface ReportData {
    start: string;
    today: string;
    from: string;
    to: string;
    summary: {
        opening: number | null;
        balance: number | null;
        incoming: number;
        customer: number;
        loanDraw: number;
        otherIn: number;
        outgoing: number;
        operational: number;
        debt: number;
        adjustment: number;
        net: number;
    };
    accounts: AccountRow[];
    employees: EmployeeRow[];
    loans: LoanRow[];
    transactions: TxRow[];
    weekly: WeeklyRow[];
    categories: Array<{ name: string; amount: number }>;
    unassigned: number;
    incomplete: number;
    receivables: number;
    categoryOptions: string[];
    jobs: Array<{ id: number; label: string; remaining: number }>;
}

interface Props {
    period: string;
    report: ReportData;
}

const KIND_LABELS: Record<string, string> = {
    EXPENSE: 'Biaya Usaha / Operasional',
    STOCK: 'Belanja Bahan / Stok',
    ASSET: 'Beli Aset / Peralatan',
    SALARY: 'Gaji Karyawan',
    BONUS: 'Bonus Karyawan',
    LOAN_DRAW: 'Pencairan Pinjaman',
    LOAN_PAY: 'Cicilan Pinjaman',
    TRANSFER: 'Transfer Antar Rekening',
    OWNER: 'Prive / Tarik Pemilik',
    OTHER_IN: 'Pemasukan Lainnya',
    CUSTOMER: 'Pembayaran Customer',
    ADJUST: 'Penyesuaian Saldo',
};

function formatRp(n: number | null | undefined): string {
    if (n === null || n === undefined) return 'Belum lengkap';
    return 'Rp ' + Math.round(n).toLocaleString('id-ID');
}

export default function FinanceIndex({ period, report }: Props) {
    const [selPeriod, setSelPeriod] = useState(period);
    const [from, setFrom] = useState(report.from);
    const [to, setTo] = useState(report.to);
    const [search, setSearch] = useState('');
    const [filterKind, setFilterKind] = useState('');
    const [filterStatus, setFilterStatus] = useState<'active' | 'all' | 'canceled'>('active');

    // Modals (Base UI Dialog)
    const [txModalOpen, setTxModalOpen] = useState(false);
    const [balanceAccount, setBalanceAccount] = useState<AccountRow | null>(null);
    const [masterEntity, setMasterEntity] = useState<'account' | 'employee' | 'loan' | null>(null);
    const [cancelTarget, setCancelTarget] = useState<TxRow | null>(null);
    const [cancelReason, setCancelReason] = useState('');
    const [canceling, setCanceling] = useState(false);

    const txForm = useForm({
        kind: 'EXPENSE',
        entry_date: report.today,
        account_id: report.accounts[0] ? String(report.accounts[0].id) : '',
        target_account_id: report.accounts[1] ? String(report.accounts[1].id) : '',
        order_id: '',
        employee_id: report.employees[0] ? String(report.employees[0].id) : '',
        loan_id: report.loans[0] ? String(report.loans[0].id) : '',
        description: '',
        category: 'Kertas',
        supplier: '',
        amount: '',
        principal: '0',
        interest: '0',
        fee: '0',
        salary_base: '0',
        salary_extra: '0',
        salary_deduction: '0',
        period_from: report.from,
        period_to: report.to,
        next_due_date: '',
        notes: '',
        confirm_duplicate: false,
        evidence: null as File | null,
    });

    const balForm = useForm({
        mode: 'current' as 'opening' | 'current',
        date: report.today,
        amount: '',
        reason: '',
    });

    const masterForm = useForm({
        name: '',
        opening_balance: '',
        position: '',
        base_salary: '0',
        lender: '',
        installment: '0',
        next_due_date: '',
        notes: '',
    });

    function applyFilter() {
        router.get(
            '/finance',
            { period: selPeriod, from: selPeriod === 'custom' ? from : undefined, to: selPeriod === 'custom' ? to : undefined },
            { preserveState: true, preserveScroll: true },
        );
    }

    function submitTx(e: React.FormEvent) {
        e.preventDefault();
        txForm.post('/finance/entries', {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Transaksi berhasil dicatat.');
                setTxModalOpen(false);
                txForm.reset('description', 'amount', 'notes', 'supplier', 'evidence', 'confirm_duplicate');
            },
            onError: (errors) => toast.error(Object.values(errors)[0] || 'Gagal mencatat transaksi.'),
        });
    }

    function submitBalance(e: React.FormEvent) {
        e.preventDefault();
        if (!balanceAccount) return;
        balForm.post(`/finance/accounts/${balanceAccount.id}/balance`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success(`Saldo ${balanceAccount.name} diperbarui.`);
                setBalanceAccount(null);
                balForm.reset('amount', 'reason');
            },
            onError: (errors) => toast.error(Object.values(errors)[0] || 'Gagal memperbarui saldo.'),
        });
    }

    function submitMaster(e: React.FormEvent) {
        e.preventDefault();
        if (!masterEntity) return;
        masterForm.post(`/finance/masters/${masterEntity}`, {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Data master berhasil ditambahkan.');
                setMasterEntity(null);
                masterForm.reset();
            },
            onError: (errors) => toast.error(Object.values(errors)[0] || 'Gagal menyimpan data master.'),
        });
    }

    function submitCancel(e: React.FormEvent) {
        e.preventDefault();
        if (!cancelTarget || !cancelReason.trim()) {
            toast.error('Alasan pembatalan wajib diisi.');
            return;
        }
        setCanceling(true);
        const url = cancelTarget.source === 'payment' ? `/finance/payments/${cancelTarget.id}/cancel` : `/finance/entries/${cancelTarget.id}/cancel`;
        router.post(
            url,
            { reason: cancelReason.trim() },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Catatan dibatalkan dan saldo dihitung ulang.');
                    setCancelTarget(null);
                    setCancelReason('');
                },
                onError: (errors) => toast.error(Object.values(errors)[0] || 'Gagal membatalkan catatan.'),
                onFinish: () => setCanceling(false),
            },
        );
    }

    const filteredTx = report.transactions.filter((tx) => {
        if (filterStatus === 'active' && !tx.active) return false;
        if (filterStatus === 'canceled' && tx.active) return false;
        if (filterKind && tx.kind !== filterKind) return false;
        if (search.trim()) {
            const hay = `${tx.description} ${tx.category} ${tx.supplier} ${tx.job_no} ${tx.employee_name} ${tx.account_name}`.toLowerCase();
            if (!hay.includes(search.trim().toLowerCase())) return false;
        }
        return true;
    });

    const maxCat = Math.max(1, ...report.categories.map((c) => c.amount));

    return (
        <BentoLayout activeTab="keuangan">
            <Head title="Keuangan" />

            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-[28px] leading-[1.15] font-semibold tracking-[-0.03em] text-ink">Keuangan</h1>
                    <p className="mt-1 text-[14px] text-ink-secondary">
                        Buku kas mulai {report.start}. Saldo, uang masuk/keluar, dan piutang dihitung dari catatan aktif.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    <a href={`/finance/export?from=${report.from}&to=${report.to}`}>
                        <Button variant="secondary" pill>
                            <DownloadSimple size={15} />
                            <span>Ekspor CSV</span>
                        </Button>
                    </a>
                    <Button variant="primary" pill onClick={() => setTxModalOpen(true)}>
                        <Plus size={15} weight="bold" />
                        <span>Catat Transaksi</span>
                    </Button>
                </div>
            </div>

            {/* Collapsible Guide */}
            <Card className="mb-4 px-5 py-3.5">
                <details>
                    <summary className="cursor-pointer text-[13.5px] font-semibold text-ink">Mulai dari sini: cara pakai Keuangan</summary>
                    <ol className="mt-3 list-decimal space-y-1.5 pl-5 text-[12.5px] leading-relaxed text-ink-secondary">
                        <li>
                            <strong className="text-ink">Siapkan saldo:</strong> klik <em>Atur / Cek Saldo</em> di kartu rekening untuk mengisi saldo awal atau mencocokkan saldo nyata.
                        </li>
                        <li>
                            <strong className="text-ink">Pembayaran customer:</strong> cukup catat 1 kali lewat Daftar Job, Invoice, atau Keuangan (otomatis tersinkronisasi).
                        </li>
                        <li>
                            <strong className="text-ink">Salah catat / dobel:</strong> klik <em>Batalkan</em> pada baris transaksi — riwayat tetap tersimpan aman secara audit.
                        </li>
                    </ol>
                </details>
            </Card>

            {/* Period Filter */}
            <Card className="mb-4 p-5">
                <div className="grid grid-cols-1 gap-3 md:grid-cols-4">
                    <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                        <span>Periode</span>
                        <Select value={selPeriod} onChange={(e) => setSelPeriod(e.target.value)}>
                            <option value="week">Minggu ini (Senin–Minggu)</option>
                            <option value="today">Hari ini</option>
                            <option value="last">Minggu lalu</option>
                            <option value="month">Bulan ini</option>
                            <option value="custom">Tanggal sendiri</option>
                        </Select>
                    </label>
                    <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                        <span>Dari</span>
                        <Input
                            type="date"
                            min={report.start}
                            value={from}
                            onChange={(e) => {
                                setFrom(e.target.value);
                                setSelPeriod('custom');
                            }}
                        />
                    </label>
                    <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                        <span>Sampai</span>
                        <Input
                            type="date"
                            min={report.start}
                            value={to}
                            onChange={(e) => {
                                setTo(e.target.value);
                                setSelPeriod('custom');
                            }}
                        />
                    </label>
                    <div className="flex items-end">
                        <Button variant="primary" pill className="w-full" onClick={applyFilter}>
                            Tampilkan
                        </Button>
                    </div>
                </div>
                {(report.incomplete > 0 || report.unassigned > 0) && (
                    <div className="mt-3 rounded-[12px] bg-warning-soft px-4 py-2.5 text-[12.5px] font-medium text-warning">
                        {report.incomplete > 0 && `Ada ${report.incomplete} rekening belum memiliki saldo awal. `}
                        {report.unassigned > 0 && `Ada ${report.unassigned} pembayaran belum ditetapkan rekeningnya.`}
                    </div>
                )}
            </Card>

            {/* 4-Card KPI Row */}
            <div className="mb-4 grid grid-cols-1 gap-3.5 sm:grid-cols-2 xl:grid-cols-4">
                <Card className="p-5">
                    <div className="text-[12.5px] font-medium text-ink-tertiary">Saldo awal periode</div>
                    <div className="mt-2 text-[22px] font-semibold tracking-[-0.025em] text-ink tabular-nums">
                        {formatRp(report.summary.opening)}
                    </div>
                    <div className="mt-1 text-[12px] text-ink-tertiary">Gabungan kas &amp; rekening</div>
                </Card>
                <Card className="p-5">
                    <div className="text-[12.5px] font-medium text-ink-tertiary">Uang masuk</div>
                    <div className="mt-2 text-[22px] font-semibold tracking-[-0.025em] text-success tabular-nums">
                        {formatRp(report.summary.incoming)}
                    </div>
                    <div className="mt-1 text-[12px] text-ink-tertiary">Customer {formatRp(report.summary.customer)}</div>
                </Card>
                <Card className="p-5">
                    <div className="text-[12.5px] font-medium text-ink-tertiary">Uang keluar</div>
                    <div className="mt-2 text-[22px] font-semibold tracking-[-0.025em] text-danger tabular-nums">
                        {formatRp(report.summary.outgoing)}
                    </div>
                    <div className="mt-1 text-[12px] text-ink-tertiary">
                        Operasional {formatRp(report.summary.operational)} · Utang {formatRp(report.summary.debt)}
                    </div>
                </Card>
                <div className="flex flex-col justify-between rounded-[var(--radius-card)] border border-transparent bg-ink p-5 text-canvas shadow-[var(--shadow-card)]">
                    <div className="flex items-center justify-between text-[12.5px] font-medium opacity-75">
                        <span>Saldo akhir tercatat</span>
                        <span className="h-2 w-2 rounded-full bg-accent" />
                    </div>
                    <div className="mt-2 text-[24px] font-semibold tracking-[-0.025em] tabular-nums">
                        {formatRp(report.summary.balance)}
                    </div>
                    <div className="mt-1 text-[12px] opacity-75">Perubahan bersih {formatRp(report.summary.net)}</div>
                </div>
            </div>

            {/* Accounts & Categories */}
            <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card className="p-5">
                    <div className="mb-3.5 flex items-center justify-between gap-2">
                        <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Kas &amp; Rekening</h2>
                        <Button size="sm" pill variant="tinted" onClick={() => setMasterEntity('account')}>
                            <Plus size={14} weight="bold" />
                            <span>Rekening</span>
                        </Button>
                    </div>
                    <div className="flex flex-col gap-3">
                        {report.accounts.map((acc) => (
                            <CardInset key={acc.id} className="p-3.5">
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <div className="text-[14px] font-semibold text-ink">{acc.name}</div>
                                        <div className="text-[12px] text-ink-tertiary tabular-nums">
                                            Awal periode {formatRp(acc.before)} · Perubahan {formatRp(acc.change)}
                                        </div>
                                    </div>
                                    <div className="text-[16px] font-semibold text-ink tabular-nums">{formatRp(acc.balance)}</div>
                                </div>
                                <div className="mt-2.5">
                                    <Button
                                        size="sm"
                                        pill
                                        variant="secondary"
                                        onClick={() => {
                                            setBalanceAccount(acc);
                                            balForm.setData({
                                                mode: 'current',
                                                date: report.today,
                                                amount: acc.balance !== null ? String(acc.balance) : '',
                                                reason: '',
                                            });
                                        }}
                                    >
                                        Atur / Cek Saldo
                                    </Button>
                                </div>
                            </CardInset>
                        ))}
                    </div>
                </Card>

                <Card className="p-5">
                    <h2 className="mb-3.5 text-[16px] font-semibold tracking-[-0.02em] text-ink">Uang Keluar ke Mana?</h2>
                    {report.categories.length === 0 ? (
                        <p className="text-[13px] text-ink-tertiary">Belum ada pengeluaran pada periode ini.</p>
                    ) : (
                        <div className="flex flex-col gap-3">
                            {report.categories.map((cat) => (
                                <div key={cat.name}>
                                    <div className="flex justify-between text-[13px] font-medium text-ink tabular-nums">
                                        <span>{cat.name}</span>
                                        <span className="font-semibold">{formatRp(cat.amount)}</span>
                                    </div>
                                    <div className="mt-1.5 h-2 overflow-hidden rounded-full bg-surface-secondary">
                                        <div
                                            className="h-full rounded-full bg-accent"
                                            style={{ width: `${Math.max(4, Math.round((cat.amount / maxCat) * 100))}%` }}
                                        />
                                    </div>
                                </div>
                            ))}
                        </div>
                    )}
                    <p className="mt-4 border-t border-hairline pt-3 text-[13px] text-ink-secondary tabular-nums">
                        Total piutang customer aktif saat ini: <strong className="font-semibold text-ink">{formatRp(report.receivables)}</strong>
                    </p>
                </Card>
            </div>

            {/* Employees & Loans */}
            <div className="mb-4 grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card className="p-5">
                    <div className="mb-3.5 flex items-center justify-between gap-2">
                        <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Karyawan</h2>
                        <Button size="sm" pill variant="tinted" onClick={() => setMasterEntity('employee')}>
                            <Plus size={14} weight="bold" />
                            <span>Karyawan</span>
                        </Button>
                    </div>
                    {report.employees.length === 0 ? (
                        <p className="text-[13px] text-ink-tertiary">Belum ada data karyawan.</p>
                    ) : (
                        <div className="flex flex-col gap-2">
                            {report.employees.map((emp) => (
                                <CardInset key={emp.id} className="flex items-center justify-between px-3.5 py-2.5 text-[13px]">
                                    <div>
                                        <div className="font-semibold text-ink">{emp.name}</div>
                                        <div className="text-[12px] text-ink-tertiary">{emp.position || 'Staf'}</div>
                                    </div>
                                    <div className="font-semibold text-ink tabular-nums">Gaji pokok {formatRp(emp.base_salary)}</div>
                                </CardInset>
                            ))}
                        </div>
                    )}
                </Card>

                <Card className="p-5">
                    <div className="mb-3.5 flex items-center justify-between gap-2">
                        <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Pinjaman Bank / Lainnya</h2>
                        <Button size="sm" pill variant="tinted" onClick={() => setMasterEntity('loan')}>
                            <Plus size={14} weight="bold" />
                            <span>Pinjaman</span>
                        </Button>
                    </div>
                    {report.loans.length === 0 ? (
                        <p className="text-[13px] text-ink-tertiary">Belum ada data pinjaman.</p>
                    ) : (
                        <div className="flex flex-col gap-2">
                            {report.loans.map((loan) => (
                                <CardInset key={loan.id} className="flex items-center justify-between px-3.5 py-2.5 text-[13px]">
                                    <div>
                                        <div className="font-semibold text-ink">
                                            {loan.name} · <span className="font-normal text-ink-secondary">{loan.lender}</span>
                                        </div>
                                        <div className="text-[12px] text-ink-tertiary">
                                            Cicilan {formatRp(loan.installment)} {loan.next_due ? `· Jatuh tempo ${loan.next_due}` : ''}
                                        </div>
                                    </div>
                                    <div className="text-right">
                                        <div className="font-semibold text-ink tabular-nums">Sisa {formatRp(loan.outstanding)}</div>
                                        {loan.overdue && <Badge tone="danger">Terlambat</Badge>}
                                    </div>
                                </CardInset>
                            ))}
                        </div>
                    )}
                </Card>
            </div>

            {/* Transactions Table */}
            <Card className="p-5">
                <div className="mb-3.5 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Transaksi ({filteredTx.length})</h2>
                        <p className="text-[12.5px] text-ink-tertiary">Semua perubahan &amp; pembatalan tersimpan permanen di tabel revisi.</p>
                    </div>
                </div>

                <div className="mb-4 grid grid-cols-1 gap-2.5 md:grid-cols-3">
                    <Input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Cari keterangan, job, supplier..."
                    />
                    <Select value={filterKind} onChange={(e) => setFilterKind(e.target.value)}>
                        <option value="">Semua jenis</option>
                        {Object.entries(KIND_LABELS).map(([k, v]) => (
                            <option key={k} value={k}>
                                {v}
                            </option>
                        ))}
                    </Select>
                    <Select value={filterStatus} onChange={(e) => setFilterStatus(e.target.value as 'active' | 'all' | 'canceled')}>
                        <option value="active">Aktif</option>
                        <option value="all">Termasuk dibatalkan</option>
                        <option value="canceled">Hanya dibatalkan</option>
                    </Select>
                </div>

                <div className="overflow-x-auto rounded-[var(--radius-inner)] border border-hairline">
                    <table className="w-full min-w-[680px] border-collapse text-[13px] tabular-nums">
                        <thead>
                            <tr className="border-b border-hairline bg-canvas/70 text-left text-[11.5px] font-medium tracking-[0.03em] text-ink-tertiary uppercase">
                                <th className="p-3">Tanggal</th>
                                <th className="p-3">Jenis / Keterangan</th>
                                <th className="p-3">Rekening</th>
                                <th className="p-3 text-right">Nominal</th>
                                <th className="p-3 text-right">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y divide-hairline">
                            {filteredTx.length === 0 ? (
                                <tr>
                                    <td colSpan={5} className="p-7 text-center text-ink-tertiary">
                                        Belum ada transaksi pada filter ini.
                                    </td>
                                </tr>
                            ) : (
                                filteredTx.map((tx) => (
                                    <tr key={`${tx.source}-${tx.id}`} className={!tx.active ? 'bg-canvas/50 opacity-60' : 'hover:bg-surface-hover'}>
                                        <td className="p-3 font-medium whitespace-nowrap text-ink">{tx.date}</td>
                                        <td className="p-3">
                                            <div className="flex flex-wrap items-center gap-1.5">
                                                <Badge tone="neutral">{KIND_LABELS[tx.kind] ?? tx.kind}</Badge>
                                                {tx.job_no && <Badge tone="accent">{tx.job_no}</Badge>}
                                                {!tx.active && <Badge tone="danger">Dibatalkan</Badge>}
                                            </div>
                                            <div className="mt-1 font-medium text-ink">{tx.description}</div>
                                            {tx.notes && <div className="text-[12px] text-ink-tertiary">{tx.notes}</div>}
                                            {tx.evidence_url && (
                                                <a
                                                    href={tx.evidence_url}
                                                    target="_blank"
                                                    rel="noreferrer"
                                                    className="mt-1 inline-flex items-center gap-1 text-[12px] font-medium text-accent hover:underline"
                                                >
                                                    <ArrowSquareOut size={13} /> Lihat bukti
                                                </a>
                                            )}
                                        </td>
                                        <td className="p-3 text-ink-secondary">
                                            {tx.account_name}
                                            {tx.target_account_name ? ` → ${tx.target_account_name}` : ''}
                                        </td>
                                        <td className="p-3 text-right font-semibold whitespace-nowrap text-ink">{formatRp(tx.amount)}</td>
                                        <td className="p-3 text-right">
                                            {tx.active && (
                                                <Button
                                                    size="sm"
                                                    pill
                                                    variant="destructive"
                                                    onClick={() => {
                                                        setCancelTarget(tx);
                                                        setCancelReason('');
                                                    }}
                                                >
                                                    <Trash size={13} />
                                                    <span>Batalkan</span>
                                                </Button>
                                            )}
                                        </td>
                                    </tr>
                                ))
                            )}
                        </tbody>
                    </table>
                </div>
            </Card>

            {/* MODAL 1: Catat Transaksi (Base UI Dialog) */}
            <Dialog open={txModalOpen} onOpenChange={setTxModalOpen}>
                <DialogContent className="w-[min(94vw,680px)]">
                    <DialogTitle>Catat Transaksi Keuangan</DialogTitle>
                    <DialogDescription>Masukkan detail pemasukan, pengeluaran, gaji, pinjaman, atau transfer antar rekening.</DialogDescription>

                    <form onSubmit={submitTx} className="mt-4 flex flex-col gap-3.5">
                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Jenis transaksi</span>
                                <Select value={txForm.data.kind} onChange={(e) => txForm.setData((data) => ({ ...data, kind: e.target.value, evidence: null }))}>
                                    {Object.entries(KIND_LABELS)
                                        .filter(([k]) => k !== 'ADJUST')
                                        .map(([k, v]) => (
                                            <option key={k} value={k}>
                                                {v}
                                            </option>
                                        ))}
                                </Select>
                            </label>
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Tanggal</span>
                                <Input
                                    type="date"
                                    required
                                    min={report.start}
                                    max={report.today}
                                    value={txForm.data.entry_date}
                                    onChange={(e) => txForm.setData('entry_date', e.target.value)}
                                />
                            </label>
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Kas / Rekening</span>
                                <Select required value={txForm.data.account_id} onChange={(e) => txForm.setData('account_id', e.target.value)}>
                                    {report.accounts.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name}
                                        </option>
                                    ))}
                                </Select>
                            </label>
                        </div>

                        {txForm.data.kind === 'TRANSFER' && (
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Ke Rekening Tujuan</span>
                                <Select required value={txForm.data.target_account_id} onChange={(e) => txForm.setData('target_account_id', e.target.value)}>
                                    {report.accounts.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name}
                                        </option>
                                    ))}
                                </Select>
                            </label>
                        )}

                        {['EXPENSE', 'STOCK', 'ASSET', 'CUSTOMER'].includes(txForm.data.kind) && (
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Job terkait {txForm.data.kind === 'CUSTOMER' ? '*' : '(opsional)'}</span>
                                <Select
                                    required={txForm.data.kind === 'CUSTOMER'}
                                    value={txForm.data.order_id}
                                    onChange={(e) => txForm.setData('order_id', e.target.value)}
                                >
                                    <option value="">(Tidak terkait job)</option>
                                    {report.jobs.map((j) => (
                                        <option key={j.id} value={j.id}>
                                            {j.label}
                                        </option>
                                    ))}
                                </Select>
                            </label>
                        )}

                        {['SALARY', 'BONUS'].includes(txForm.data.kind) && (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Karyawan *</span>
                                    <Select required value={txForm.data.employee_id} onChange={(e) => txForm.setData('employee_id', e.target.value)}>
                                        {report.employees.map((emp) => (
                                            <option key={emp.id} value={emp.id}>
                                                {emp.name}
                                            </option>
                                        ))}
                                    </Select>
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Periode mulai</span>
                                    <Input
                                        type="date"
                                        required
                                        value={txForm.data.period_from}
                                        onChange={(e) => txForm.setData('period_from', e.target.value)}
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Periode selesai</span>
                                    <Input
                                        type="date"
                                        required
                                        value={txForm.data.period_to}
                                        onChange={(e) => txForm.setData('period_to', e.target.value)}
                                    />
                                </label>
                                {txForm.data.kind === 'SALARY' && (
                                    <>
                                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                            <span>Gaji pokok (Rp)</span>
                                            <Input
                                                type="number"
                                                min={0}
                                                value={txForm.data.salary_base}
                                                onChange={(e) => txForm.setData('salary_base', e.target.value)}
                                                className="tabular-nums"
                                            />
                                        </label>
                                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                            <span>Lembur / tambahan (Rp)</span>
                                            <Input
                                                type="number"
                                                min={0}
                                                value={txForm.data.salary_extra}
                                                onChange={(e) => txForm.setData('salary_extra', e.target.value)}
                                                className="tabular-nums"
                                            />
                                        </label>
                                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                            <span>Potongan (Rp)</span>
                                            <Input
                                                type="number"
                                                min={0}
                                                value={txForm.data.salary_deduction}
                                                onChange={(e) => txForm.setData('salary_deduction', e.target.value)}
                                                className="tabular-nums"
                                            />
                                        </label>
                                    </>
                                )}
                            </div>
                        )}

                        {['LOAN_DRAW', 'LOAN_PAY'].includes(txForm.data.kind) && (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink sm:col-span-3">
                                    <span>Pinjaman *</span>
                                    <Select required value={txForm.data.loan_id} onChange={(e) => txForm.setData('loan_id', e.target.value)}>
                                        {report.loans.map((l) => (
                                            <option key={l.id} value={l.id}>
                                                {l.name} ({l.lender}) · Sisa {formatRp(l.outstanding)}
                                            </option>
                                        ))}
                                    </Select>
                                </label>
                                {txForm.data.kind === 'LOAN_PAY' && (
                                    <>
                                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                            <span>Pokok (Rp)</span>
                                            <Input
                                                type="number"
                                                min={0}
                                                value={txForm.data.principal}
                                                onChange={(e) => txForm.setData('principal', e.target.value)}
                                                className="tabular-nums"
                                            />
                                        </label>
                                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                            <span>Bunga (Rp)</span>
                                            <Input
                                                type="number"
                                                min={0}
                                                value={txForm.data.interest}
                                                onChange={(e) => txForm.setData('interest', e.target.value)}
                                                className="tabular-nums"
                                            />
                                        </label>
                                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                            <span>Admin / denda (Rp)</span>
                                            <Input
                                                type="number"
                                                min={0}
                                                value={txForm.data.fee}
                                                onChange={(e) => txForm.setData('fee', e.target.value)}
                                                className="tabular-nums"
                                            />
                                        </label>
                                    </>
                                )}
                            </div>
                        )}

                        {!['SALARY', 'LOAN_PAY'].includes(txForm.data.kind) && (
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Nominal (Rp) *</span>
                                    <Input
                                        type="number"
                                        required
                                        min={1}
                                        value={txForm.data.amount}
                                        onChange={(e) => txForm.setData('amount', e.target.value)}
                                        placeholder="Contoh: 250000"
                                        className="tabular-nums"
                                    />
                                </label>
                                {['EXPENSE', 'STOCK', 'ASSET', 'OWNER', 'OTHER_IN'].includes(txForm.data.kind) && (
                                    <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                        <span>Kategori</span>
                                        <Input
                                            list="finCatList"
                                            value={txForm.data.category}
                                            onChange={(e) => txForm.setData('category', e.target.value)}
                                        />
                                        <datalist id="finCatList">
                                            {report.categoryOptions.map((c) => (
                                                <option key={c} value={c} />
                                            ))}
                                        </datalist>
                                    </label>
                                )}
                            </div>
                        )}

                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                            <span>Keterangan *</span>
                            <Input
                                required
                                value={txForm.data.description}
                                onChange={(e) => txForm.setData('description', e.target.value)}
                                placeholder="Contoh: Beli tinta CMYK 4 kaleng"
                            />
                        </label>

                        {txForm.data.kind !== 'CUSTOMER' && (
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Bukti JPG / PNG / WebP / PDF (opsional, maks 4 MB)</span>
                                <input
                                    type="file"
                                    accept="image/jpeg,image/png,image/webp,application/pdf"
                                    onChange={(e) => txForm.setData('evidence', e.target.files?.[0] ?? null)}
                                    className="block w-full text-[12.5px] text-ink-secondary file:mr-3 file:rounded-[8px] file:border-0 file:bg-surface-secondary file:px-3 file:py-1.5 file:text-[12px] file:font-medium file:text-ink"
                                />
                            </label>
                        )}

                        <DialogFooter>
                            <Button variant="secondary" pill onClick={() => setTxModalOpen(false)}>
                                Tutup
                            </Button>
                            <Button type="submit" variant="primary" pill disabled={txForm.processing}>
                                {txForm.processing ? 'Menyimpan...' : 'Simpan Transaksi'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 2: Atur Saldo Rekening */}
            <Dialog open={balanceAccount !== null} onOpenChange={(open) => !open && setBalanceAccount(null)}>
                <DialogContent>
                    <DialogTitle>Atur Saldo · {balanceAccount?.name}</DialogTitle>
                    <DialogDescription>Cocokkan saldo nyata atau atur saldo awal periode ({report.start}).</DialogDescription>
                    <form onSubmit={submitBalance} className="mt-4 flex flex-col gap-3">
                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                            <span>Mode saldo</span>
                            <Select value={balForm.data.mode} onChange={(e) => balForm.setData('mode', e.target.value as 'opening' | 'current')}>
                                <option value="current">Update saldo nyata saat ini (pencocokan)</option>
                                <option value="opening">Isi / ubah saldo awal ({report.start})</option>
                            </Select>
                        </label>
                        {balForm.data.mode === 'current' && (
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Tanggal pengecekan</span>
                                <Input
                                    type="date"
                                    min={report.start}
                                    max={report.today}
                                    value={balForm.data.date}
                                    onChange={(e) => balForm.setData('date', e.target.value)}
                                />
                            </label>
                        )}
                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                            <span>Nominal saldo (Rp) *</span>
                            <Input
                                type="number"
                                min={0}
                                required
                                value={balForm.data.amount}
                                onChange={(e) => balForm.setData('amount', e.target.value)}
                                className="tabular-nums"
                            />
                        </label>
                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                            <span>Catatan</span>
                            <Input
                                value={balForm.data.reason}
                                onChange={(e) => balForm.setData('reason', e.target.value)}
                                placeholder="Sesuai mutasi BCA / hitung kas fisik"
                            />
                        </label>
                        <DialogFooter>
                            <Button variant="secondary" pill onClick={() => setBalanceAccount(null)}>
                                Batal
                            </Button>
                            <Button type="submit" variant="primary" pill disabled={balForm.processing}>
                                Simpan Saldo
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 3: Tambah Master */}
            <Dialog open={masterEntity !== null} onOpenChange={(open) => !open && setMasterEntity(null)}>
                <DialogContent>
                    <DialogTitle>
                        Tambah {masterEntity === 'account' ? 'Rekening' : masterEntity === 'employee' ? 'Karyawan' : 'Pinjaman'}
                    </DialogTitle>
                    <form onSubmit={submitMaster} className="mt-4 flex flex-col gap-3">
                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                            <span>Nama *</span>
                            <Input required value={masterForm.data.name} onChange={(e) => masterForm.setData('name', e.target.value)} />
                        </label>
                        {masterEntity === 'account' && (
                            <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                <span>Saldo awal (opsional, Rp)</span>
                                <Input
                                    type="number"
                                    min={0}
                                    value={masterForm.data.opening_balance}
                                    onChange={(e) => masterForm.setData('opening_balance', e.target.value)}
                                    className="tabular-nums"
                                />
                            </label>
                        )}
                        {masterEntity === 'employee' && (
                            <>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Posisi / pekerjaan</span>
                                    <Input value={masterForm.data.position} onChange={(e) => masterForm.setData('position', e.target.value)} />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Gaji pokok (Rp) *</span>
                                    <Input
                                        type="number"
                                        min={0}
                                        required
                                        value={masterForm.data.base_salary}
                                        onChange={(e) => masterForm.setData('base_salary', e.target.value)}
                                        className="tabular-nums"
                                    />
                                </label>
                            </>
                        )}
                        {masterEntity === 'loan' && (
                            <>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Bank / Pemberi pinjaman *</span>
                                    <Input required value={masterForm.data.lender} onChange={(e) => masterForm.setData('lender', e.target.value)} />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Sisa pokok awal (Rp) *</span>
                                    <Input
                                        type="number"
                                        min={0}
                                        required
                                        value={masterForm.data.opening_balance}
                                        onChange={(e) => masterForm.setData('opening_balance', e.target.value)}
                                        className="tabular-nums"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Cicilan rutin (Rp)</span>
                                    <Input
                                        type="number"
                                        min={0}
                                        value={masterForm.data.installment}
                                        onChange={(e) => masterForm.setData('installment', e.target.value)}
                                        className="tabular-nums"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Jatuh tempo terdekat</span>
                                    <Input
                                        type="date"
                                        value={masterForm.data.next_due_date}
                                        onChange={(e) => masterForm.setData('next_due_date', e.target.value)}
                                    />
                                </label>
                            </>
                        )}
                        <DialogFooter>
                            <Button variant="secondary" pill onClick={() => setMasterEntity(null)}>
                                Batal
                            </Button>
                            <Button type="submit" variant="primary" pill disabled={masterForm.processing}>
                                Simpan
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>

            {/* MODAL 4: Batalkan Catatan */}
            <Dialog open={cancelTarget !== null} onOpenChange={(open) => !open && !canceling && setCancelTarget(null)}>
                <DialogContent>
                    <DialogTitle className="text-danger">Batalkan Catatan</DialogTitle>
                    <DialogDescription>
                        {cancelTarget && (
                            <>
                                Batalkan <strong className="text-ink">{cancelTarget.description}</strong> ({formatRp(cancelTarget.amount)},{' '}
                                {cancelTarget.date})? Riwayat tetap disimpan di audit trail dan saldo akan dihitung ulang.
                            </>
                        )}
                    </DialogDescription>
                    <form onSubmit={submitCancel} className="mt-4 flex flex-col gap-3">
                        <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                            <span>Alasan pembatalan *</span>
                            <Input
                                required
                                autoFocus
                                value={cancelReason}
                                onChange={(e) => setCancelReason(e.target.value)}
                                placeholder="Contoh: Tercatat dua kali / salah nominal"
                            />
                        </label>
                        <DialogFooter>
                            <Button variant="secondary" pill disabled={canceling} onClick={() => setCancelTarget(null)}>
                                Tutup
                            </Button>
                            <Button type="submit" variant="destructive" pill disabled={canceling}>
                                {canceling ? 'Memproses...' : 'Ya, Batalkan'}
                            </Button>
                        </DialogFooter>
                    </form>
                </DialogContent>
            </Dialog>
        </BentoLayout>
    );
}
