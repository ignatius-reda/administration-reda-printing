import { Button, Card, CardInset, Input, NumericInput, Select, toast } from '@/components/design-core';
import BentoLayout, { type Segment } from '@/layouts/bento-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { FileText, Plus, Trash } from '@phosphor-icons/react';
import { useRef } from 'react';

type DetailRow = {
    print_type: string;
    title: string;
    paper_size: string;
    paper_type: string;
    quantity: string;
    color: string;
    banner_material: string;
    length_m: string;
    width_m: string;
    finishing: string;
    machine: string;
    druk: string;
    notes: string;
};

interface ExistingOrder {
    id: number;
    job_no: string;
    segment: Segment;
    customer_name: string;
    customer_phone: string;
    customer_address: string;
    title: string;
    order_type: string;
    deadline: string;
    priority: string;
    received_by: string;
    details: DetailRow[];
}

interface Props {
    segment: Segment;
    order: ExistingOrder | null;
    jobOptions: Array<{ id: number; job_no: string; customer_name: string; title: string }>;
    customers: Array<{ id: number; name: string; phone: string | null; address: string | null }>;
    lists: Record<string, string[]>;
}

const emptyRow = (defaultType: string): DetailRow => ({
    print_type: defaultType || 'Buku',
    title: '',
    paper_size: '',
    paper_type: '',
    quantity: '',
    color: '',
    banner_material: '',
    length_m: '',
    width_m: '',
    finishing: '',
    machine: '',
    druk: '',
    notes: '',
});

export default function SpkForm({ segment, order, jobOptions, customers, lists }: Props) {
    const jenisList = lists.Jenis_Cetakan ?? ['Buku', 'Majalah', 'Banner', 'Lainnya'];
    const kertasList = lists.Kertas ?? [];
    const warnaList = lists.Warna ?? [];
    const mesinList = lists.Mesin ?? [];
    const bannerList = lists.Bahan_Banner ?? [];
    const prioritasList = lists.Prioritas ?? ['Biasa', 'Urgent'];

    const form = useForm({
        segment: order?.segment ?? segment,
        customer_name: order?.customer_name ?? '',
        customer_phone: order?.customer_phone ?? '',
        customer_address: order?.customer_address ?? '',
        title: order?.title ?? '',
        order_type: order?.order_type ?? jenisList[0] ?? 'Buku',
        deadline: order?.deadline ?? '',
        priority: order?.priority ?? 'Biasa',
        received_by: order?.received_by ?? '',
        details: order?.details?.length ? order.details : [emptyRow(jenisList[0] ?? 'Buku')],
    });

    const phoneAutoFilledRef = useRef(false);
    const addressAutoFilledRef = useRef(false);

    function handleCustomerChange(name: string) {
        const match = customers.find((c) => c.name.toLowerCase() === name.trim().toLowerCase());
        if (match) {
            phoneAutoFilledRef.current = true;
            addressAutoFilledRef.current = true;
            form.setData((prev) => ({
                ...prev,
                customer_name: name,
                customer_phone: match.phone ?? '',
                customer_address: match.address ?? '',
            }));
            return;
        }

        if (phoneAutoFilledRef.current || addressAutoFilledRef.current) {
            const clearPhone = phoneAutoFilledRef.current;
            const clearAddress = addressAutoFilledRef.current;
            phoneAutoFilledRef.current = false;
            addressAutoFilledRef.current = false;
            form.setData((prev) => ({
                ...prev,
                customer_name: name,
                customer_phone: clearPhone ? '' : prev.customer_phone,
                customer_address: clearAddress ? '' : prev.customer_address,
            }));
            return;
        }

        form.setData('customer_name', name);
    }

    function updateRow(index: number, patch: Partial<DetailRow>) {
        const next = form.data.details.map((row, idx) => (idx === index ? { ...row, ...patch } : row));
        form.setData('details', next);
    }

    function addRow() {
        form.setData('details', [...form.data.details, emptyRow(form.data.order_type)]);
    }

    function removeRow(index: number) {
        if (form.data.details.length <= 1) return;
        form.setData(
            'details',
            form.data.details.filter((_, idx) => idx !== index),
        );
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        const opts = {
            preserveScroll: true,
            onSuccess: () => toast.success(order ? `SPK ${order.job_no} diperbarui.` : 'SPK baru berhasil dibuat.'),
            onError: (errors: Record<string, string>) => toast.error(Object.values(errors)[0] || 'Periksa kembali isian SPK.'),
        };
        if (order) form.put(`/spk/${order.id}`, opts);
        else form.post('/spk', opts);
    }

    return (
        <BentoLayout
            activeTab="spk"
            segment={form.data.segment}
            onSegmentChange={(next) => {
                if (!order) router.get(`/spk?segment=${next}`);
                else toast.info('Segmen job tersimpan tidak bisa diganti. Pilih SPK Baru untuk segmen lain.');
            }}
        >
            <Head title={order ? `SPK ${order.job_no}` : 'SPK Baru'} />

            <div className="mb-6 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 className="text-[28px] leading-[1.15] font-semibold tracking-[-0.03em] text-ink">
                        {order ? `SPK · ${order.job_no}` : 'Buat SPK Baru'}
                    </h1>
                    <p className="mt-1 text-[14px] text-ink-secondary">
                        Isi langkah 1 sampai 3. Nomor SPK / Job dibuat otomatis saat disimpan.
                    </p>
                </div>
                {order && (
                    <a href={`/jobs/${order.id}/pdf/spk`} target="_blank" rel="noreferrer">
                        <Button variant="tinted" pill>
                            <FileText size={16} />
                            <span>Cetak / Preview PDF SPK</span>
                        </Button>
                    </a>
                )}
            </div>

            {/* Job Picker */}
            <Card className="mb-4 p-5">
                <label htmlFor="spk-pick" className="block text-[13px] font-medium text-ink">
                    Mau bikin yang mana?
                </label>
                <Select
                    id="spk-pick"
                    value={order ? String(order.id) : ''}
                    onChange={(e) => {
                        const val = e.target.value;
                        router.get(val ? `/spk/${val}` : `/spk?segment=${form.data.segment}`);
                    }}
                    className="mt-1.5"
                >
                    <option value="">+ SPK Baru</option>
                    {jobOptions.map((j) => (
                        <option key={j.id} value={j.id}>
                            {j.job_no} | {j.customer_name} | {j.title}
                        </option>
                    ))}
                </Select>
            </Card>

            <form onSubmit={submit} className="flex flex-col gap-4">
                {/* Step 1: Customer */}
                <Card className="p-5 sm:p-6">
                    <div className="mb-4 flex items-center gap-3">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent text-[13px] font-semibold text-accent-fg">
                            1
                        </span>
                        <div>
                            <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Siapa customernya?</h2>
                            <p className="text-[12.5px] text-ink-tertiary">
                                Ketik nama customer. Kalau sudah pernah order, kontak otomatis terisi.
                            </p>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3.5 md:grid-cols-2">
                        <label htmlFor="s_nama" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                            <span>Nama customer *</span>
                            <Input
                                id="s_nama"
                                list="custList"
                                required
                                value={form.data.customer_name}
                                onChange={(e) => handleCustomerChange(e.target.value)}
                                placeholder="Contoh: Pak Rahman Harapan Baru"
                            />
                            <datalist id="custList">
                                {customers.map((c) => (
                                    <option key={c.id} value={c.name} />
                                ))}
                            </datalist>
                        </label>

                        <label htmlFor="s_kontak" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                            <span>Nomor HP / WA</span>
                            <Input
                                id="s_kontak"
                                type="tel"
                                value={form.data.customer_phone}
                                onChange={(e) => {
                                    phoneAutoFilledRef.current = false;
                                    form.setData('customer_phone', e.target.value);
                                }}
                                placeholder="0812xxxxxxx"
                            />
                        </label>

                        <label htmlFor="s_alamat" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink md:col-span-2">
                            <span>Alamat customer (muncul di invoice)</span>
                            <Input
                                id="s_alamat"
                                value={form.data.customer_address}
                                onChange={(e) => {
                                    addressAutoFilledRef.current = false;
                                    form.setData('customer_address', e.target.value);
                                }}
                                placeholder="Contoh: Jl. Raya Bogor No. 10, Jakarta"
                            />
                        </label>
                    </div>
                </Card>

                {/* Step 2: Order Metadata */}
                <Card className="p-5 sm:p-6">
                    <div className="mb-4 flex items-center gap-3">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent text-[13px] font-semibold text-accent-fg">
                            2
                        </span>
                        <div>
                            <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Pekerjaannya apa?</h2>
                            <p className="text-[12.5px] text-ink-tertiary">Judul job, jenis cetakan awal, target selesai, dan prioritas.</p>
                        </div>
                    </div>

                    <div className="grid grid-cols-1 gap-3.5 md:grid-cols-2 lg:grid-cols-4">
                        <label htmlFor="s_job" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink md:col-span-2 lg:col-span-4">
                            <span>Judul job *</span>
                            <Input
                                id="s_job"
                                required
                                value={form.data.title}
                                onChange={(e) => form.setData('title', e.target.value)}
                                placeholder="Contoh: Buku Lagu Natal"
                            />
                        </label>

                        <label htmlFor="s_jenis" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                            <span>Jenis order awal</span>
                            <Select id="s_jenis" value={form.data.order_type} onChange={(e) => form.setData('order_type', e.target.value)}>
                                {jenisList.map((j) => (
                                    <option key={j} value={j}>
                                        {j}
                                    </option>
                                ))}
                            </Select>
                        </label>

                        <label htmlFor="s_deadline" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                            <span>Target selesai</span>
                            <Input
                                id="s_deadline"
                                type="date"
                                value={form.data.deadline}
                                onChange={(e) => form.setData('deadline', e.target.value)}
                            />
                        </label>

                        <label htmlFor="s_prioritas" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                            <span>Prioritas</span>
                            <Select id="s_prioritas" value={form.data.priority} onChange={(e) => form.setData('priority', e.target.value)}>
                                {prioritasList.map((p) => (
                                    <option key={p} value={p}>
                                        {p}
                                    </option>
                                ))}
                            </Select>
                        </label>

                        <label htmlFor="s_diterima" className="flex flex-col gap-1.5 text-[13px] font-medium text-ink">
                            <span>Diterima oleh</span>
                            <Input
                                id="s_diterima"
                                value={form.data.received_by}
                                onChange={(e) => form.setData('received_by', e.target.value)}
                                placeholder="Nama penerima"
                            />
                        </label>
                    </div>
                </Card>

                {/* Step 3: Multi-row Job Details */}
                <Card className="p-5 sm:p-6">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                        <div className="flex items-center gap-3">
                            <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-accent text-[13px] font-semibold text-accent-fg">
                                3
                            </span>
                            <div>
                                <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">Rincian yang dicetak</h2>
                                <p className="text-[12.5px] text-ink-tertiary">Satu baris untuk satu bagian (mis. COVER dan ISI BUKU).</p>
                            </div>
                        </div>
                        <Button size="sm" pill variant="tinted" onClick={addRow}>
                            <Plus size={14} weight="bold" />
                            <span>Tambah Baris</span>
                        </Button>
                    </div>

                    <div className="flex flex-col gap-3">
                        {form.data.details.map((row, idx) => {
                            const isBanner = row.print_type === 'Banner';
                            return (
                                <CardInset key={idx} className="p-4">
                                    <div className="mb-3 flex items-center justify-between">
                                        <span className="text-[12.5px] font-semibold text-ink">Baris #{idx + 1}</span>
                                        {form.data.details.length > 1 && (
                                            <Button size="sm" pill variant="destructive" onClick={() => removeRow(idx)}>
                                                <Trash size={13} />
                                                <span>Hapus</span>
                                            </Button>
                                        )}
                                    </div>

                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                                        <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                            <span>Jenis cetakan</span>
                                            <Select value={row.print_type} onChange={(e) => updateRow(idx, { print_type: e.target.value })}>
                                                {jenisList.map((j) => (
                                                    <option key={j} value={j}>
                                                        {j}
                                                    </option>
                                                ))}
                                            </Select>
                                        </label>

                                        <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                            <span>Judul / bagian</span>
                                            <Input
                                                value={row.title}
                                                onChange={(e) => updateRow(idx, { title: e.target.value })}
                                                placeholder="COVER / ISI BUKU"
                                            />
                                        </label>

                                        {isBanner ? (
                                            <>
                                                <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                    <span>Bahan banner</span>
                                                    <Select
                                                        value={row.banner_material}
                                                        onChange={(e) => updateRow(idx, { banner_material: e.target.value })}
                                                    >
                                                        <option value="">Pilih bahan</option>
                                                        {bannerList.map((b) => (
                                                            <option key={b} value={b}>
                                                                {b}
                                                            </option>
                                                        ))}
                                                    </Select>
                                                </label>
                                                <div className="grid grid-cols-2 gap-2">
                                                    <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                        <span>P (m)</span>
                                                        <NumericInput
                                                            allowDecimal
                                                            value={row.length_m}
                                                            onValueChange={(val) => updateRow(idx, { length_m: val > 0 ? String(val) : '' })}
                                                        />
                                                    </label>
                                                    <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                        <span>L (m)</span>
                                                        <NumericInput
                                                            allowDecimal
                                                            value={row.width_m}
                                                            onValueChange={(val) => updateRow(idx, { width_m: val > 0 ? String(val) : '' })}
                                                        />
                                                    </label>
                                                </div>
                                            </>
                                        ) : (
                                            <>
                                                <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                    <span>Ukuran kertas</span>
                                                    <Input
                                                        value={row.paper_size}
                                                        onChange={(e) => updateRow(idx, { paper_size: e.target.value })}
                                                        placeholder="45 x 32,5 cm"
                                                    />
                                                </label>
                                                <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                    <span>Kertas</span>
                                                    <Input
                                                        list="kertasList"
                                                        value={row.paper_type}
                                                        onChange={(e) => updateRow(idx, { paper_type: e.target.value })}
                                                        placeholder="Pilih atau ketik"
                                                    />
                                                </label>
                                            </>
                                        )}

                                        <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                            <span>Jumlah (lembar / pcs)</span>
                                            <NumericInput
                                                value={row.quantity}
                                                onValueChange={(val) => updateRow(idx, { quantity: val > 0 ? String(val) : '' })}
                                            />
                                        </label>

                                        <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                            <span>Warna / separasi</span>
                                            <Input
                                                list="warnaList"
                                                value={row.color}
                                                onChange={(e) => updateRow(idx, { color: e.target.value })}
                                                placeholder="Pilih atau ketik"
                                            />
                                        </label>

                                        <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                            <span>Mesin</span>
                                            <Input
                                                list="mesinList"
                                                value={row.machine}
                                                onChange={(e) => updateRow(idx, { machine: e.target.value })}
                                                placeholder="Pilih atau ketik"
                                            />
                                        </label>

                                        <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                            <span>Finishing / Catatan</span>
                                            <Input
                                                value={row.notes}
                                                onChange={(e) => updateRow(idx, { notes: e.target.value })}
                                                placeholder="Druk / laminasi / jilid"
                                            />
                                        </label>
                                    </div>
                                </CardInset>
                            );
                        })}
                    </div>

                    <datalist id="kertasList">
                        {kertasList.map((k) => (
                            <option key={k} value={k} />
                        ))}
                    </datalist>
                    <datalist id="warnaList">
                        {warnaList.map((w) => (
                            <option key={w} value={w} />
                        ))}
                    </datalist>
                    <datalist id="mesinList">
                        {mesinList.map((m) => (
                            <option key={m} value={m} />
                        ))}
                    </datalist>
                </Card>

                <div className="flex flex-wrap items-center justify-end gap-3">
                    <Button type="submit" size="lg" pill variant="primary" disabled={form.processing}>
                        {form.processing ? 'Menyimpan...' : order ? 'Simpan Perubahan SPK' : 'Simpan & Buat SPK'}
                    </Button>
                </div>
            </form>
        </BentoLayout>
    );
}
