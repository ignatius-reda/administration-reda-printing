import { Badge, Button, Card, CardInset, Input, NumericInput, Select, toast } from '@/components/design-core';
import BentoLayout, { type Segment } from '@/layouts/bento-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { FileText, Plus, Trash } from '@phosphor-icons/react';
import { useEffect, useRef } from 'react';

type ComponentPart = {
    name: string;
    value: number;
};

type InvoiceRow = {
    item_type: string;
    description: string;
    qty: number;
    unit: string;
    unit_price: number;
    folds: number;
    calc_mode: 'unit' | 'sum' | 'fixed' | 'direct';
    components_json: ComponentPart[];
    fixed_cost: number;
};

type CostRow = {
    nama: string;
    satuan: string;
    qty: number;
    harga: number;
};

interface OrderInvoiceData {
    id: number;
    job_no: string;
    segment: Segment;
    customer_name: string;
    title: string;
    deadline: string;
    due_date: string;
    print_completed_date: string;
    quantity_count: number | null;
    quantity_unit: string;
    extra_cost: number;
    discount: number;
    ppn_percent: number;
    total: number;
    paid: number;
    remaining: number;
    material_cost: number;
    other_cost: number;
    calculation_json: { rows: CostRow[]; mode: 'persen' | 'rupiah'; nilai: number } | null;
    items: InvoiceRow[];
}

interface Props {
    segment: Segment;
    todayIso: string;
    isCreating: boolean;
    jobOptions: Array<{ id: number; job_no: string; customer_name: string; title: string }>;
    customers: Array<{ id: number; name: string; phone: string | null }>;
    accounts: Array<{ id: number; code: string; name: string }>;
    order: OrderInvoiceData | null;
}

const ITEM_TYPES = ['Model', 'Ongkos Cetak', 'Druk', 'Lipat', 'Potong', 'Cetak', 'Jasa', 'Bahan', 'Utang', 'Lain'];

const DEFAULT_UNITS: Record<string, string> = {
    Model: 'plat',
    'Ongkos Cetak': 'plat',
    Druk: 'lembar',
    Lipat: 'lembar',
    Potong: 'kg',
    Cetak: 'plat',
};

function formatRp(n: number): string {
    return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
}

function calcRowSubtotal(row: InvoiceRow): number {
    if (row.item_type === 'Lipat') {
        const sisa = Math.max(0, (row.qty || 0) - 3000);
        return 150000 + Math.round(Math.max(1, row.folds || 1) * 10 * sisa);
    }
    if (row.item_type === 'Druk') {
        return Math.round((Number(row.qty) || 0) * Math.max(1, Number(row.folds) || 1) * (Number(row.unit_price) || 0));
    }
    const q = row.calc_mode === 'direct' ? 1 : Number(row.qty || 0);
    let price = Number(row.unit_price || 0);
    if (row.calc_mode === 'sum') {
        price = (row.components_json || []).reduce((s, c) => s + Number(c.value || 0), 0);
    }
    const fixed = row.calc_mode === 'fixed' ? Number(row.fixed_cost || 0) : 0;
    return Math.round(fixed + price * q);
}

export default function InvoiceForm({ segment, todayIso, isCreating, jobOptions, customers, accounts, order }: Props) {
    const defaultCalc = order?.calculation_json ?? { rows: [{ nama: '', satuan: '', qty: 1, harga: 0 }], mode: 'persen' as const, nilai: 25 };
    const createMode = !order && isCreating;
    const activeSegment = order?.segment ?? segment;

    const form = useForm({
        segment: activeSegment,
        customer_name: order?.customer_name ?? '',
        customer_phone: '',
        title: order?.title ?? '',
        invoice_date: todayIso,
        quantity_count: order?.quantity_count ?? '',
        quantity_unit: order?.quantity_unit ?? 'buku',
        due_date: order?.due_date ?? '',
        print_completed_date: order?.print_completed_date ?? '',
        extra_cost: order?.extra_cost ?? 0,
        discount: order?.discount ?? 0,
        ppn_percent: order?.ppn_percent ?? 0,
        material_cost: order?.material_cost ?? 0,
        other_cost: order?.other_cost ?? 0,
        calculation: defaultCalc,
        items: order?.items?.length
            ? order.items
            : [
                  {
                      item_type: 'Cetak',
                      description: order?.title ?? '',
                      qty: 1,
                      unit: 'plat',
                      unit_price: 0,
                      folds: 1,
                      calc_mode: 'unit' as const,
                      components_json: [],
                      fixed_cost: 0,
                  },
              ],
        dp_amount: 0,
        payment_account_id: accounts[0] ? String(accounts[0].id) : '',
        payment_date: todayIso,
        payment_request_id: `inv-dp-${order?.id ?? 0}-${Date.now()}`,
        confirm_duplicate: false,
    });

    const isReal = activeSegment === 'real';
    const phoneAutoFilledRef = useRef(false);

    useEffect(() => {
        if (form.data.segment !== activeSegment) {
            form.setData('segment', activeSegment);
        }
    }, [activeSegment]);
    const prodCost = form.data.calculation.rows.reduce((s, r) => s + Math.round((Number(r.qty) || 0) * (Number(r.harga) || 0)), 0);
    const prodProfit =
        form.data.calculation.mode === 'persen'
            ? Math.round((prodCost * (Number(form.data.calculation.nilai) || 0)) / 100)
            : Math.round(Number(form.data.calculation.nilai) || 0);
    const prodSale = prodCost + prodProfit;
    const qtyNum = Number(form.data.quantity_count || 0);

    const subtotal = isReal ? prodSale : form.data.items.reduce((s, row) => s + calcRowSubtotal(row), 0);
    const dpp = subtotal + Number(form.data.extra_cost || 0) - Number(form.data.discount || 0);
    const ppnRp = Math.round((dpp * Number(form.data.ppn_percent || 0)) / 100);
    const total = dpp + ppnRp;
    const paidAfter = (order?.paid ?? 0) + Number(form.data.dp_amount || 0);
    const remaining = total - paidAfter;
    const margin = dpp - (isReal ? prodCost : Number(form.data.material_cost || 0) + Number(form.data.other_cost || 0));

    function updateItem(idx: number, patch: Partial<InvoiceRow>) {
        form.setData(
            'items',
            form.data.items.map((r, i) => (i === idx ? { ...r, ...patch } : r)),
        );
    }

    function updateCostRow(idx: number, patch: Partial<CostRow>) {
        form.setData('calculation', {
            ...form.data.calculation,
            rows: form.data.calculation.rows.map((r, i) => (i === idx ? { ...r, ...patch } : r)),
        });
    }

    function handleCustomerInput(value: string) {
        const match = customers.find((c) => c.name.toLowerCase() === value.trim().toLowerCase());
        if (match) {
            phoneAutoFilledRef.current = true;
            form.setData((prev) => ({
                ...prev,
                customer_name: value,
                customer_phone: match.phone ?? '',
            }));
            return;
        }

        if (phoneAutoFilledRef.current) {
            phoneAutoFilledRef.current = false;
            form.setData((prev) => ({
                ...prev,
                customer_name: value,
                customer_phone: '',
            }));
            return;
        }

        form.setData('customer_name', value);
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        if (order) {
            form.put(`/invoices/${order.id}`, {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success(`Invoice ${order.job_no} tersimpan.`);
                    form.setData('dp_amount', 0);
                },
                onError: (errors) => toast.error(Object.values(errors)[0] || 'Periksa kembali isian invoice.'),
            });
            return;
        }
        if (createMode) {
            form.post('/invoices', {
                preserveScroll: true,
                onSuccess: () => toast.success('Invoice baru berhasil dibuat.'),
                onError: (errors) => toast.error(Object.values(errors)[0] || 'Periksa kembali isian invoice.'),
            });
        }
    }

    return (
        <BentoLayout
            activeTab="inv"
            segment={activeSegment}
            onSegmentChange={(next) => router.get(createMode ? `/invoices?segment=${next}&new=1` : `/invoices?segment=${next}`)}
        >
            <Head title={order ? `Invoice ${order.job_no}` : createMode ? 'Invoice Baru' : 'Invoice'} />

            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-[28px] leading-[1.15] font-semibold tracking-[-0.03em] text-ink">
                        {order ? `Invoice · ${order.job_no}` : createMode ? 'Invoice Baru (Tanpa SPK)' : 'Buat / Edit Invoice'}
                    </h1>
                    <p className="mt-1 text-[14px] text-ink-secondary">
                        Subtotal, total, sisa tagihan, dan perkiraan untung dihitung otomatis.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    {!createMode && (
                        <Button
                            type="button"
                            variant="primary"
                            pill
                            onClick={() => router.get(`/invoices?segment=${activeSegment}&new=1`)}
                        >
                            <Plus size={15} weight="bold" />
                            <span>Invoice Baru</span>
                        </Button>
                    )}
                    {order && order.total > 0 && (
                        <a href={`/jobs/${order.id}/pdf/invoice`} target="_blank" rel="noreferrer">
                            <Button variant="tinted" pill>
                                <FileText size={16} />
                                <span>Cetak / Preview PDF Invoice</span>
                            </Button>
                        </a>
                    )}
                </div>
            </div>

            {/* Job Picker */}
            <Card className="mb-4 p-5">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <label htmlFor="inv-pick" className="block text-[13px] font-medium text-ink">
                        Invoice untuk job yang mana?
                    </label>
                    {createMode && (
                        <Badge tone="neutral">Mode Invoice Baru (tanpa SPK)</Badge>
                    )}
                </div>
                <Select
                    id="inv-pick"
                    value={order ? String(order.id) : ''}
                    onChange={(e) => router.get(e.target.value ? `/invoices/${e.target.value}` : `/invoices?segment=${activeSegment}`)}
                    className="mt-1.5"
                >
                    <option value="">{createMode ? '(Sedang membuat Invoice Baru — pilih job untuk pindah ke edit)' : '(Pilih job terlebih dahulu)'}</option>
                    {jobOptions.map((j) => (
                        <option key={j.id} value={j.id}>
                            {j.job_no} | {j.customer_name} | {j.title}
                        </option>
                    ))}
                </Select>
                {order && (
                    <p className="mt-2.5 text-[13px] text-ink-secondary">
                        Customer: <strong className="font-semibold text-ink">{order.customer_name}</strong> · Pekerjaan:{' '}
                        <strong className="font-semibold text-ink">{order.title}</strong>
                    </p>
                )}
            </Card>

            {(order || createMode) && (
                <form onSubmit={submit} className="flex flex-col gap-4">
                    {/* Identitas Invoice Baru (tanpa SPK) */}
                    {createMode && (
                        <Card className="p-5 sm:p-6">
                            <h2 className="mb-4 text-[16px] font-semibold tracking-[-0.02em] text-ink">
                                Data Customer &amp; Pekerjaan
                            </h2>
                            <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                                <label htmlFor="i_customer" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                    <span>Nama Customer *</span>
                                    <Input
                                        id="i_customer"
                                        list="inv-customers-list"
                                        required
                                        value={form.data.customer_name}
                                        onChange={(e) => handleCustomerInput(e.target.value)}
                                        placeholder="Pilih atau ketik nama customer baru"
                                    />
                                    <datalist id="inv-customers-list">
                                        {customers.map((c) => (
                                            <option key={c.id} value={c.name} />
                                        ))}
                                    </datalist>
                                </label>
                                <label htmlFor="i_phone" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                    <span>Telepon / WA (opsional)</span>
                                    <Input
                                        id="i_phone"
                                        value={form.data.customer_phone}
                                        onChange={(e) => {
                                            phoneAutoFilledRef.current = false;
                                            form.setData('customer_phone', e.target.value);
                                        }}
                                        placeholder="08xxxxxxxxxx"
                                    />
                                </label>
                                <label htmlFor="i_title" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                    <span>Judul Pekerjaan *</span>
                                    <Input
                                        id="i_title"
                                        required
                                        value={form.data.title}
                                        onChange={(e) => form.setData('title', e.target.value)}
                                        placeholder="Contoh: Cetak Brosur / Lipat Buku"
                                    />
                                </label>
                                <label htmlFor="i_inv_date" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                    <span>Tanggal Invoice</span>
                                    <Input
                                        id="i_inv_date"
                                        type="date"
                                        value={form.data.invoice_date}
                                        onChange={(e) => form.setData('invoice_date', e.target.value)}
                                    />
                                </label>
                            </div>
                        </Card>
                    )}
                    {/* Oplah */}
                    <Card className="p-5">
                        <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2">
                            <label htmlFor="i_qty" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>Oplah / jumlah total cetak {isReal ? '*' : '(opsional)'}</span>
                                <NumericInput
                                    id="i_qty"
                                    required={isReal}
                                    value={form.data.quantity_count}
                                    onValueChange={(val) => form.setData('quantity_count', val > 0 ? val : '')}
                                    placeholder="Contoh: 15.000"
                                />
                            </label>
                            <label htmlFor="i_unit" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>Satuan oplah (bebas ketik)</span>
                                <Input
                                    id="i_unit"
                                    value={form.data.quantity_unit}
                                    onChange={(e) => form.setData('quantity_unit', e.target.value)}
                                    placeholder="lembar / buku / eksemplar / pcs"
                                />
                            </label>
                        </div>
                    </Card>

                    {/* Segment-specific billing */}
                    {isReal ? (
                        <Card className="p-5 sm:p-6">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">
                                        Kalkulasi Biaya Internal (Terima Jadi)
                                    </h2>
                                    <p className="text-[12.5px] text-ink-tertiary">Rincian HPP &amp; margin tidak tampil di invoice customer.</p>
                                </div>
                                <Button
                                    size="sm"
                                    pill
                                    variant="tinted"
                                    onClick={() =>
                                        form.setData('calculation', {
                                            ...form.data.calculation,
                                            rows: [...form.data.calculation.rows, { nama: '', satuan: '', qty: 1, harga: 0 }],
                                        })
                                    }
                                >
                                    <Plus size={14} weight="bold" />
                                    <span>Komponen</span>
                                </Button>
                            </div>

                            <div className="flex flex-col gap-2.5">
                                {form.data.calculation.rows.map((row, idx) => (
                                    <CardInset key={idx} className="grid grid-cols-2 gap-2.5 p-3 md:grid-cols-5">
                                        <Input
                                            value={row.nama}
                                            onChange={(e) => updateCostRow(idx, { nama: e.target.value })}
                                            placeholder="Nama komponen"
                                            className="col-span-2"
                                        />
                                        <NumericInput
                                            allowDecimal
                                            value={row.qty}
                                            onValueChange={(val) => updateCostRow(idx, { qty: val })}
                                            placeholder="Qty"
                                        />
                                        <NumericInput
                                            value={row.harga}
                                            onValueChange={(val) => updateCostRow(idx, { harga: val })}
                                            placeholder="Harga (Rp)"
                                        />
                                        <div className="flex items-center justify-between gap-2 text-[13px] font-semibold text-ink tabular-nums">
                                            <span>{formatRp(Math.round((row.qty || 0) * (row.harga || 0)))}</span>
                                            {form.data.calculation.rows.length > 1 && (
                                                <Button
                                                    size="icon"
                                                    variant="destructive"
                                                    aria-label="Hapus komponen"
                                                    onClick={() =>
                                                        form.setData('calculation', {
                                                            ...form.data.calculation,
                                                            rows: form.data.calculation.rows.filter((_, i) => i !== idx),
                                                        })
                                                    }
                                                >
                                                    <Trash size={14} />
                                                </Button>
                                            )}
                                        </div>
                                    </CardInset>
                                ))}
                            </div>

                            <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                    <span>Mode keuntungan</span>
                                    <Select
                                        value={form.data.calculation.mode}
                                        onChange={(e) =>
                                            form.setData('calculation', { ...form.data.calculation, mode: e.target.value as 'persen' | 'rupiah' })
                                        }
                                    >
                                        <option value="persen">Persentase (%)</option>
                                        <option value="rupiah">Nominal Rupiah</option>
                                    </Select>
                                </label>
                                <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                    <span>Nilai keuntungan</span>
                                    <NumericInput
                                        allowDecimal={form.data.calculation.mode === 'persen'}
                                        value={form.data.calculation.nilai}
                                        onValueChange={(val) => form.setData('calculation', { ...form.data.calculation, nilai: val })}
                                    />
                                </label>
                            </div>
                            <p className="mt-3 text-[13px] text-ink-secondary tabular-nums">
                                Total HPP: <strong className="text-ink">{formatRp(prodCost)}</strong> · Harga per {form.data.quantity_unit}:{' '}
                                <strong className="text-ink">{qtyNum > 0 ? formatRp(prodSale / qtyNum) : 'Isi jumlah cetak'}</strong>
                            </p>
                        </Card>
                    ) : (
                        <Card className="p-5 sm:p-6">
                            <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                                <div className="flex flex-wrap items-center gap-3">
                                    <span className="flex h-8 w-8 items-center justify-center rounded-full bg-accent text-[13px] font-semibold text-accent-fg">
                                        1
                                    </span>
                                    <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Rincian Tagihan (Broker)</h2>
                                    {(() => {
                                        const models = form.data.items.filter((it) => it.item_type === 'Model');
                                        if (models.length === 0) return null;
                                        const totalPlates = models.reduce((s, m) => s + (Number(m.qty) || 0), 0);
                                        return (
                                            <Badge tone="neutral" className="tabular-nums">
                                                Komponen plat: {models.length} model · {Math.round(totalPlates).toLocaleString('id-ID')} plat
                                            </Badge>
                                        );
                                    })()}
                                </div>
                                <Button
                                    type="button"
                                    size="sm"
                                    pill
                                    variant="tinted"
                                    onClick={() =>
                                        form.setData('items', [
                                            ...form.data.items,
                                            {
                                                item_type: 'Ongkos Cetak',
                                                description: '',
                                                qty: 1,
                                                unit: 'plat',
                                                unit_price: 0,
                                                folds: 4,
                                                calc_mode: 'unit',
                                                components_json: [],
                                                fixed_cost: 0,
                                            },
                                        ])
                                    }
                                >
                                    <Plus size={14} weight="bold" />
                                    <span>Tambah Baris</span>
                                </Button>
                            </div>

                            <div className="flex flex-col gap-3">
                                {form.data.items.map((row, idx) => (
                                    <CardInset key={idx} className="p-4">
                                        <div className="mb-2.5 flex items-center justify-between">
                                            <span className="text-[12.5px] font-semibold text-ink">Tagihan #{idx + 1}</span>
                                            {form.data.items.length > 1 && (
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    pill
                                                    variant="destructive"
                                                    onClick={() => form.setData('items', form.data.items.filter((_, i) => i !== idx))}
                                                >
                                                    <Trash size={13} />
                                                    <span>Hapus</span>
                                                </Button>
                                            )}
                                        </div>

                                        <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>Jenis</span>
                                                <Select
                                                    value={row.item_type}
                                                    onChange={(e) => {
                                                        const nextType = e.target.value;
                                                        const prevDefault = DEFAULT_UNITS[row.item_type] ?? '';
                                                        const nextUnit =
                                                            !row.unit || row.unit === prevDefault
                                                                ? (DEFAULT_UNITS[nextType] ?? row.unit)
                                                                : row.unit;
                                                        updateItem(idx, {
                                                            item_type: nextType,
                                                            unit: nextUnit,
                                                            folds: nextType === 'Druk' && (!row.folds || row.folds < 1) ? 4 : row.folds,
                                                        });
                                                    }}
                                                >
                                                    {ITEM_TYPES.map((t) => (
                                                        <option key={t} value={t}>
                                                            {t}
                                                        </option>
                                                    ))}
                                                </Select>
                                            </label>

                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary lg:col-span-2">
                                                <span>Keterangan *</span>
                                                <Input
                                                    required
                                                    value={row.description}
                                                    onChange={(e) => updateItem(idx, { description: e.target.value })}
                                                    placeholder={
                                                        row.item_type === 'Model'
                                                            ? 'Contoh: Model 1 — Box Natal Merah'
                                                            : row.item_type === 'Druk'
                                                              ? 'Contoh: Druk 1 — Box Natal Merah'
                                                              : 'Contoh: Ongkos cetak 1'
                                                    }
                                                />
                                            </label>

                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>
                                                    {row.item_type === 'Lipat'
                                                        ? 'Jumlah lembar'
                                                        : row.item_type === 'Druk'
                                                          ? 'Lembar druk'
                                                          : row.item_type === 'Model' || row.item_type === 'Ongkos Cetak'
                                                            ? 'Jumlah plat'
                                                            : 'Qty'}
                                                </span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={row.qty}
                                                    onValueChange={(val) => updateItem(idx, { qty: val })}
                                                />
                                            </label>

                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>Satuan (label)</span>
                                                <Input
                                                    value={row.unit}
                                                    onChange={(e) => updateItem(idx, { unit: e.target.value })}
                                                    placeholder="lembar / plat / buku"
                                                />
                                            </label>

                                            {row.item_type === 'Lipat' ? (
                                                <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                    <span>Jumlah lipatan (x)</span>
                                                    <NumericInput
                                                        value={row.folds}
                                                        onValueChange={(val) => updateItem(idx, { folds: val })}
                                                    />
                                                </label>
                                            ) : row.item_type === 'Druk' ? (
                                                <div className="grid grid-cols-2 gap-2">
                                                    <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                        <span>Plat</span>
                                                        <NumericInput
                                                            value={row.folds}
                                                            onValueChange={(val) => updateItem(idx, { folds: val })}
                                                        />
                                                    </label>
                                                    <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                        <span>Tarif (Rp)</span>
                                                        <NumericInput
                                                            allowDecimal
                                                            value={row.unit_price}
                                                            onValueChange={(val) => updateItem(idx, { unit_price: val })}
                                                        />
                                                    </label>
                                                </div>
                                            ) : (
                                                <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                    <span>{row.item_type === 'Model' ? 'Harga plat (0 = customer)' : 'Harga satuan (Rp)'}</span>
                                                    <NumericInput
                                                        allowDecimal
                                                        value={row.unit_price}
                                                        onValueChange={(val) => updateItem(idx, { unit_price: val })}
                                                    />
                                                </label>
                                            )}
                                        </div>

                                        <div className="mt-3 flex items-center justify-between rounded-[10px] bg-surface-secondary px-3 py-2 text-[12.5px] font-semibold text-ink tabular-nums">
                                            <span className="text-ink-secondary">
                                                {row.item_type === 'Lipat'
                                                    ? `Fix Rp 150.000 (3.000 lbr) + druk ${row.folds}x`
                                                    : row.item_type === 'Druk'
                                                      ? `${Number(row.qty || 0).toLocaleString('id-ID')} × ${Math.max(1, Number(row.folds || 1))} plat × ${formatRp(row.unit_price)}`
                                                      : row.item_type === 'Model' && Number(row.unit_price || 0) <= 0
                                                        ? `${Number(row.qty || 0).toLocaleString('id-ID')} ${row.unit || 'plat'} · disediakan customer`
                                                        : row.item_type === 'Ongkos Cetak'
                                                          ? `${Number(row.qty || 0).toLocaleString('id-ID')} ${row.unit || 'plat'} × ${formatRp(row.unit_price)} (1.000 lembar pertama)`
                                                          : `${Number(row.qty || 0).toLocaleString('id-ID')}${row.unit ? ` ${row.unit}` : ''} × ${formatRp(row.unit_price)}`}
                                            </span>
                                            <span>Subtotal: {formatRp(calcRowSubtotal(row))}</span>
                                        </div>
                                    </CardInset>
                                ))}
                            </div>
                        </Card>
                    )}

                    {/* Diskon, Pajak, Jatuh Tempo & DP */}
                    <Card className="p-5 sm:p-6">
                        <h2 className="mb-4 text-[16px] font-semibold tracking-[-0.02em] text-ink">Diskon, Pajak, Jatuh Tempo &amp; DP</h2>
                        <div className="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-4">
                            <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>Biaya tambahan (Rp)</span>
                                <NumericInput
                                    value={form.data.extra_cost}
                                    onValueChange={(val) => form.setData('extra_cost', val)}
                                />
                            </label>
                            <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>Diskon (Rp)</span>
                                <NumericInput
                                    value={form.data.discount}
                                    onValueChange={(val) => form.setData('discount', val)}
                                />
                            </label>
                            <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>PPN (%)</span>
                                <NumericInput
                                    allowDecimal
                                    value={form.data.ppn_percent}
                                    onValueChange={(val) => form.setData('ppn_percent', val)}
                                />
                            </label>
                            <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>Jatuh tempo (opsional)</span>
                                <Input
                                    type="date"
                                    value={form.data.due_date}
                                    onChange={(e) => form.setData('due_date', e.target.value)}
                                />
                            </label>

                            {!isReal && (
                                <>
                                    <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                        <span>Biaya bahan internal (Rp)</span>
                                        <NumericInput
                                            value={form.data.material_cost}
                                            onValueChange={(val) => form.setData('material_cost', val)}
                                        />
                                    </label>
                                    <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                        <span>Biaya lain internal (Rp)</span>
                                        <NumericInput
                                            value={form.data.other_cost}
                                            onValueChange={(val) => form.setData('other_cost', val)}
                                        />
                                    </label>
                                </>
                            )}

                            <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>DP / bayar baru sekarang (Rp)</span>
                                <NumericInput
                                    value={form.data.dp_amount}
                                    onValueChange={(val) => form.setData('dp_amount', val)}
                                />
                            </label>
                            <label className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                                <span>Masuk ke rekening</span>
                                <Select
                                    value={form.data.payment_account_id}
                                    onChange={(e) => form.setData('payment_account_id', e.target.value)}
                                >
                                    {accounts.map((a) => (
                                        <option key={a.id} value={a.id}>
                                            {a.name}
                                        </option>
                                    ))}
                                </Select>
                            </label>
                        </div>
                    </Card>

                    {/* Sticky Contrast Summary Dock */}
                    <div className="sticky bottom-3 z-20 rounded-[var(--radius-card)] bg-ink p-5 text-canvas shadow-[var(--shadow-dialog)]">
                        <div className="grid grid-cols-2 gap-x-6 gap-y-1.5 text-[12.5px] tabular-nums sm:grid-cols-4">
                            <div>
                                <span className="opacity-70">Subtotal: </span>
                                <strong className="font-semibold">{formatRp(subtotal)}</strong>
                            </div>
                            <div>
                                <span className="opacity-70">PPN ({form.data.ppn_percent}%): </span>
                                <strong className="font-semibold">{formatRp(ppnRp)}</strong>
                            </div>
                            <div>
                                <span className="opacity-70">Sudah dibayar: </span>
                                <strong className="font-semibold">{formatRp(paidAfter)}</strong>
                            </div>
                            <div>
                                <span className="opacity-70">Perkiraan untung: </span>
                                <strong className="font-semibold text-success">{formatRp(margin)}</strong>
                            </div>
                        </div>

                        <div className="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-canvas/15 pt-3">
                            <div className="flex flex-wrap items-center gap-5 tabular-nums">
                                <div>
                                    <div className="text-[11px] font-medium tracking-[0.04em] uppercase opacity-70">TOTAL TAGIHAN</div>
                                    <div className="text-[22px] font-semibold tracking-[-0.025em]">{formatRp(total)}</div>
                                </div>
                                <div>
                                    <div className="text-[11px] font-medium tracking-[0.04em] uppercase opacity-70">SISA TAGIHAN</div>
                                    <Badge tone={remaining > 0 ? 'warning' : 'success'} className="mt-0.5 text-[13px] font-semibold">
                                        {formatRp(remaining)}
                                    </Badge>
                                </div>
                            </div>

                            <button
                                type="submit"
                                disabled={form.processing}
                                className="focus-ring inline-flex h-11 cursor-pointer items-center rounded-full bg-canvas px-6 text-[14px] font-semibold text-ink transition-transform hover:opacity-90 active:scale-[0.97] disabled:opacity-50"
                            >
                                {form.processing ? 'Menyimpan...' : 'Simpan Invoice'}
                            </button>
                        </div>
                    </div>
                </form>
            )}
        </BentoLayout>
    );
}
