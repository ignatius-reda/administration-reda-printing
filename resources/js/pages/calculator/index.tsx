import {
    Badge,
    Button,
    Card,
    CardInset,
    Input,
    NumericInput,
    SegmentedControl,
    Select,
    toast,
} from '@/components/design-core';
import BentoLayout from '@/layouts/bento-layout';
import { Head, router, useForm } from '@inertiajs/react';
import { ArrowRight, FileText, Plus, Trash } from '@phosphor-icons/react';
import { useMemo, useState } from 'react';

interface PaperRow {
    id: number;
    name: string;
    length_cm: number;
    width_cm: number;
    gsm: number;
    price_per_kg: number;
}

interface PresetRow {
    id: number;
    name: string;
    mode: 'lengkap' | 'ongkos';
    is_default: boolean;
    config_json: {
        fields?: Record<string, number>;
        persen?: number;
        bulat?: number;
    };
}

interface QuoteRow {
    id: number;
    mode: 'lengkap' | 'ongkos';
    job_name: string;
    customer_name: string | null;
    phone: string | null;
    unit: string;
    oplah: number | null;
    payload_json: Record<string, unknown>;
    total_cost: number;
    total_price: number;
    unit_price: number;
}

interface Props {
    quotes: QuoteRow[];
    presets: PresetRow[];
    papers: PaperRow[];
}

type ViewTab = 'list' | 'lengkap' | 'ongkos' | 'presets' | 'papers';

const plateUnits = ['1/1', '2/1', '2/2', '4/1', '4/2', '4/3', '4/4'];

function formatRp(n: number): string {
    return 'Rp ' + Math.round(n || 0).toLocaleString('id-ID');
}

function formatUnitPrice(n: number): string {
    return 'Rp ' + n.toLocaleString('id-ID', { maximumFractionDigits: 2 });
}

function platesPerSet(component: Record<string, number | string>): number {
    const match = String(component.unit_plat ?? '').trim().match(/^([0-9]+)\s*\/\s*([0-9]+)$/);
    const resolved = match ? Number(match[1]) + Number(match[2]) : 0;
    return resolved > 0 && resolved <= 1e9 ? resolved : Number(component.plat ?? 0);
}

function calcClient(d: {
    mode: 'lengkap' | 'ongkos';
    ongkos_per_component?: boolean;
    oplah: number;
    persen: number;
    diskon: number;
    bulat: number;
    fields: Record<string, number>;
    isi: Record<string, number>;
    cover: Record<string, number>;
    plats: Array<Record<string, number | string>>;
    extra: Array<{ nama: string; qty: number; harga: number }>;
}) {
    const lines: Array<{ name: string; qty: number; rate: number; total: number }> = [];
    const pos = (name: string, qty: number, rate: number) => {
        if (qty > 0 && rate > 0) lines.push({ name, qty, rate, total: qty * rate });
    };
    const paper = (name: string, sheets: number, o: Record<string, number>) => {
        if (sheets <= 0) return;
        const kg = (sheets * (o.panjang || 0) * (o.lebar || 0) * (o.gsm || 0)) / 1e7;
        pos(`${name} (kg)`, kg, o.harga || 0);
    };
    const f = d.fields || {};
    const v = (k: string) => Number(f[k] || 0);
    let qty = Number(d.oplah || 0);
    let totalBahanKertas = 0;
    const perComponent = d.mode === 'ongkos' && d.ongkos_per_component;
    const components: Array<{ subtotal: number; persen: number; diskon: number }> = [];

    if (d.mode === 'lengkap') {
        const perLembar = v('perLembar') || 1;
        const halaman = v('halaman');
        const sheets = halaman / perLembar;
        const plateSheets = halaman / (v('perLembarPlat') || perLembar);
        const bahan = v('bahan');
        totalBahanKertas = sheets * bahan;
        const innerPaper = d.isi || {};
        const rim = totalBahanKertas / (v('up') || 1) / 500;
        const rimPrice = (innerPaper.panjang || 0) * (innerPaper.lebar || 0) * (innerPaper.gsm || 0) * ((innerPaper.harga || 0) / 20_000);
        pos('Kertas isi (rim)', rim, rimPrice);
        paper('Kertas cover', v('cover') / (v('perCover') || 1), d.cover || {});
        pos('Plat isi', v('plat') * plateSheets, v('hargaPlat'));
        pos('Cetak isi', v('plat') * plateSheets, v('cetak'));
        const drukBahan = halaman === 1 ? totalBahanKertas : bahan;
        pos('Druk isi', v('plat') * plateSheets * Math.max(0, drukBahan - v('pengurang')), v('druk'));
        pos('Plat cover', v('platCover'), v('hargaPlatCover'));
        pos('Cetak cover', v('platCover'), v('cetakCover'));
        pos('Druk cover', v('platCover') * Math.max(0, v('cover') - v('pengurang')), v('drukCover'));
        const lipat = Math.max(0, totalBahanKertas - 3000) * v('faktor') * v('tarifLipat') + v('tetap');
        pos('Lipat', 1, lipat);
        pos('Komplit', 1, lipat / 2);
        pos('Bending', v('tinggi') * v('tebal') * bahan, v('bending'));
        pos('Wrapping', v('tinggiWrap') * v('tebal') * bahan, v('wrapping'));
        pos('Kirim', 1, v('kirim'));
    } else {
        qty = 0;
        let folded = false;
        let remainingFoldThreshold = 3000;
        (d.plats || []).forEach((p, i) => {
            const q = Number(p.oplah || 0);
            const plates = (perComponent ? platesPerSet(p) : Number(p.plat || 0)) * Number(p.set || 0);
            const firstLine = lines.length;
            qty += q;
            pos(`Plat ${i + 1}`, plates, p.owner === 'customer' ? 0 : Number(p.harga || 0));
            pos(`Cetak ${i + 1}`, plates, Number(p.cetak || 0));
            pos(`Druk ${i + 1}`, plates * Math.max(0, q - 1000), perComponent ? Number(p.druk || 0) : v('druk'));
            const foldQty = Math.max(0, q - remainingFoldThreshold);
            remainingFoldThreshold = Math.max(0, remainingFoldThreshold - q);
            const foldFactor = Number(p.lipat || 0);
            if (foldFactor > 0) {
                folded = folded || q > 0;
                pos(`Lipat ${i + 1}`, foldQty * foldFactor, Number(p.tarif || 0));
            }
            if (perComponent) {
                pos(`Potong ${i + 1}`, Number(p.berat || 0), Number(p.potong || 0));
                components.push({
                    subtotal: lines.slice(firstLine).reduce((sum, line) => sum + line.total, 0),
                    persen: Number(p.persen || 0),
                    diskon: Number(p.diskon || 0),
                });
            }
        });
        if (folded) {
            pos('Biaya tetap lipat', 1, 150000);
            if (perComponent) components[0].subtotal += 150000;
        }
        if (!perComponent) pos('Potong (kg)', v('berat'), v('potong'));
    }

    (d.extra || []).forEach((p) => pos(p.nama || 'Biaya tambahan', Number(p.qty || 0), Number(p.harga || 0)));

    const biaya = lines.reduce((a, b) => a + b.total, 0);
    const gain = perComponent ? components.reduce((sum, p) => sum + (p.subtotal * p.persen) / 100, 0) : (biaya * d.persen) / 100;
    const discount = perComponent ? components.reduce((sum, p) => sum + p.diskon, 0) : d.diskon;
    const beforeDiscount = biaya + gain;
    const total = Math.max(0, beforeDiscount - discount);
    const step = Number(d.bulat || 0);
    const rawUnit = qty > 0 ? total / qty : 0;
    const unit = step > 0 ? Math.ceil(rawUnit / step) * step : rawUnit;

    return { lines, qty, biaya, gain, total, unit, totalBahanKertas, discount, beforeDiscount };
}

export default function CalculatorIndex({ quotes, presets, papers }: Props) {
    const [view, setView] = useState<ViewTab>('list');
    const [editingQuoteId, setEditingQuoteId] = useState<number | null>(null);

    const [mode, setMode] = useState<'lengkap' | 'ongkos'>('lengkap');
    const [ongkosPerComponent, setOngkosPerComponent] = useState(false);
    const [nama, setNama] = useState('');
    const [pelanggan, setPelanggan] = useState('');
    const [telepon, setTelepon] = useState('');
    const [satuan, setSatuan] = useState('buku');
    const [oplah, setOplah] = useState<number>(500);
    const [persen, setPersen] = useState<number>(25);
    const [diskon, setDiskon] = useState<number>(0);
    const [bulat, setBulat] = useState<number>(500);
    const [fields, setFields] = useState<Record<string, number>>({
        bahan: 550,
        halaman: 100,
        perLembar: 16,
        up: 2,
        plat: 2,
        hargaPlat: 37000,
        cetak: 60000,
        druk: 20,
        pengurang: 1000,
        potong: 1000,
    });
    const [isi, setIsi] = useState<Record<string, number>>({ panjang: 109, lebar: 79, gsm: 70, harga: 15500 });
    const [cover, setCover] = useState<Record<string, number>>({ panjang: 109, lebar: 79, gsm: 230, harga: 17200 });
    const [plats, setPlats] = useState<Array<Record<string, number | string>>>([
        { nama: '', oplah: 2000, plat: 4, set: 2, harga: 37000, cetak: 60000, lipat: 0, tarif: 10, owner: 'reda' },
    ]);
    const [extra, setExtra] = useState<Array<{ nama: string; qty: number; harga: number }>>([]);
    const [saving, setSaving] = useState(false);

    const [presetName, setPresetName] = useState('');
    const [presetDefault, setPresetDefault] = useState(false);
    const paperForm = useForm({ name: '', length_cm: '109', width_cm: '79', gsm: '70', price_per_kg: '15500' });
    const perComponentPricing = mode === 'ongkos' && ongkosPerComponent;

    const hasil = useMemo(
        () => calcClient({ mode, ongkos_per_component: perComponentPricing, oplah, persen, diskon, bulat, fields, isi, cover, plats, extra }),
        [mode, perComponentPricing, oplah, persen, diskon, bulat, fields, isi, cover, plats, extra],
    );

    function openNew(nextMode: 'lengkap' | 'ongkos') {
        setEditingQuoteId(null);
        setMode(nextMode);
        setOngkosPerComponent(nextMode === 'ongkos');
        const def = presets.find((p) => p.is_default && p.mode === nextMode);
        if (nextMode === 'ongkos') {
            setPlats([{
                nama: '', oplah: 2000, unit_plat: '2/2', plat: 0, set: 2, harga: 37000, cetak: 60000, lipat: 0, tarif: 10, owner: 'reda',
                druk: def?.config_json.fields?.druk ?? 20, potong: def?.config_json.fields?.potong ?? 1000, persen: def?.config_json.persen ?? 25,
            }]);
        }
        if (def?.config_json) {
            setFields((prev) => ({ ...prev, perLembarPlat: 0, ...(def.config_json.fields ?? {}) }));
            if (def.config_json.persen !== undefined) setPersen(def.config_json.persen);
            if (def.config_json.bulat !== undefined) setBulat(def.config_json.bulat);
        }
        setView(nextMode);
    }

    function openQuote(q: QuoteRow) {
        const p = q.payload_json as Record<string, unknown>;
        setEditingQuoteId(q.id);
        setMode(q.mode);
        setOngkosPerComponent(Boolean(p.ongkos_per_component));
        setNama(q.job_name);
        setPelanggan(q.customer_name ?? '');
        setTelepon(q.phone ?? '');
        setSatuan(q.unit || 'buku');
        setOplah(Number(p.oplah ?? q.oplah ?? 0));
        setPersen(Number(p.persen ?? 25));
        setDiskon(Number(p.diskon ?? 0));
        setBulat(Number(p.bulat ?? 0));
        setFields((p.fields as Record<string, number>) ?? {});
        setIsi((p.isi as Record<string, number>) ?? {});
        setCover((p.cover as Record<string, number>) ?? {});
        setPlats(
            (p.plats as Array<Record<string, number | string>>) ?? [
                { oplah: 1000, plat: 4, set: 1, harga: 37000, cetak: 60000, lipat: 0, tarif: 10, owner: 'reda' },
            ],
        );
        setExtra((p.extra as Array<{ nama: string; qty: number; harga: number }>) ?? []);
        setView(q.mode);
    }

    function saveQuote() {
        if (!nama.trim()) return toast.error('Isi nama pekerjaan terlebih dahulu.');
        if (perComponentPricing && hasil.discount > hasil.beforeDiscount) {
            return toast.error('Diskon melebihi total penawaran.');
        }
        setSaving(true);
        const savedPlats = plats.map((row) => {
            const savedRow = { ...row };
            delete savedRow.unit_plat_choice;
            return savedRow;
        });
        const payload = { mode, ongkos_per_component: perComponentPricing, nama, pelanggan, telepon, satuan, oplah, persen, diskon, bulat, fields, isi, cover, plats: savedPlats, extra };
        const opts = {
            preserveScroll: true,
            onSuccess: () => {
                toast.success('Penawaran berhasil disimpan.');
                setView('list');
            },
            onError: (errors: Record<string, string>) => toast.error(Object.values(errors)[0] || 'Gagal menyimpan penawaran.'),
            onFinish: () => setSaving(false),
        };
        if (editingQuoteId) router.put(`/calculator/quotes/${editingQuoteId}`, payload, opts);
        else router.post('/calculator/quotes', payload, opts);
    }

    function savePreset() {
        if (!presetName.trim()) return toast.error('Isi nama preset tarif.');
        const config = perComponentPricing
            ? { fields: { druk: Number(plats[0]?.druk ?? 0), potong: Number(plats[0]?.potong ?? 0) }, persen: Number(plats[0]?.persen ?? 0), bulat }
            : { fields, persen, bulat };
        router.post(
            '/calculator/presets',
            { name: presetName.trim(), mode, is_default: presetDefault, config_json: config },
            {
                preserveScroll: true,
                onSuccess: () => {
                    toast.success('Preset tarif tersimpan.');
                    setPresetName('');
                    setPresetDefault(false);
                },
            },
        );
    }

    function applyPreset(presetId: string) {
        const p = presets.find((x) => String(x.id) === presetId);
        if (!p?.config_json) return;
        setFields((prev) => ({ ...prev, perLembarPlat: 0, ...(p.config_json.fields ?? {}) }));
        if (p.config_json.persen !== undefined) setPersen(p.config_json.persen);
        if (p.config_json.bulat !== undefined) setBulat(p.config_json.bulat);
        if (perComponentPricing) {
            const { fields: rates, persen: margin } = p.config_json;
            setPlats((rows) => rows.map((row) => ({
                ...row,
                druk: rates?.druk ?? row.druk ?? 0,
                potong: rates?.potong ?? row.potong ?? 0,
                persen: margin ?? row.persen ?? 0,
            })));
        }
        toast.success(`Preset "${p.name}" diterapkan.`);
    }

    function applyPaper(target: 'isi' | 'cover', paperId: string) {
        const p = papers.find((x) => String(x.id) === paperId);
        if (!p) return;
        const val = { panjang: p.length_cm, lebar: p.width_cm, gsm: p.gsm, harga: p.price_per_kg };
        if (target === 'isi') setIsi(val);
        else setCover(val);
    }

    const modePresets = useMemo(() => presets.filter((p) => p.mode === mode), [presets, mode]);

    function handleTabChange(next: ViewTab) {
        if (next === 'lengkap' || next === 'ongkos') {
            openNew(next);
        } else {
            setView(next);
        }
    }

    return (
        <BentoLayout activeTab="kalkulator">
            <Head title="Kalkulator Cetak" />

            <div className="mb-5">
                <h1 className="text-[28px] leading-[1.15] font-semibold tracking-[-0.03em] text-ink">Kalkulator Cetak</h1>
                <p className="mt-1 text-[14px] text-ink-secondary">
                    Hitung &amp; simpan penawaran lengkap (Terima Jadi) maupun ongkos cetak (Broker), kelola preset tarif &amp; daftar kertas.
                </p>
            </div>

            {/* Spring SegmentedControl Sub-Nav */}
            <div className="mb-5 overflow-x-auto pb-1">
                <SegmentedControl
                    aria-label="Menu kalkulator"
                    value={view}
                    onValueChange={handleTabChange}
                    options={[
                        { value: 'list', label: 'Penawaran' },
                        { value: 'lengkap', label: 'Hitung Baru' },
                        { value: 'ongkos', label: 'Ongkos Cetak' },
                        { value: 'presets', label: 'Preset' },
                        { value: 'papers', label: 'Kertas' },
                    ]}
                />
            </div>

            {/* VIEW 1: DAFTAR PENAWARAN */}
            {view === 'list' && (
                <Card className="p-5 sm:p-6">
                    <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
                        <h2 className="text-[17px] font-semibold tracking-[-0.02em] text-ink">Daftar Penawaran ({quotes.length})</h2>
                        <div className="flex gap-2">
                            <Button size="sm" pill variant="primary" onClick={() => openNew('lengkap')}>
                                <Plus size={14} weight="bold" />
                                <span>Hitung Baru</span>
                            </Button>
                            <Button size="sm" pill variant="secondary" onClick={() => openNew('ongkos')}>
                                Ongkos Cetak
                            </Button>
                        </div>
                    </div>

                    {quotes.length === 0 ? (
                        <CardInset className="border-dashed py-8 text-center text-[13.5px] text-ink-tertiary">
                            Belum ada penawaran tersimpan. Klik <strong className="text-ink">Hitung Baru</strong> untuk mulai.
                        </CardInset>
                    ) : (
                        <div className="overflow-x-auto rounded-[var(--radius-inner)] border border-hairline">
                            <table className="w-full min-w-[640px] border-collapse text-[13px] tabular-nums">
                                <thead>
                                    <tr className="border-b border-hairline bg-canvas/70 text-left text-[11.5px] font-medium tracking-[0.03em] text-ink-tertiary uppercase">
                                        <th className="p-3">Pekerjaan / Pelanggan</th>
                                        <th className="p-3">Jenis</th>
                                        <th className="p-3 text-right">Total</th>
                                        <th className="p-3 text-right">Harga / Unit</th>
                                        <th className="p-3 text-right">Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody className="divide-y divide-hairline">
                                    {quotes.map((q) => (
                                        <tr key={q.id} className="hover:bg-surface-hover">
                                            <td className="p-3">
                                                <div className="font-semibold text-ink">{q.job_name}</div>
                                                <div className="text-[12px] text-ink-tertiary">{q.customer_name || '-'}</div>
                                            </td>
                                            <td className="p-3">
                                                <Badge tone={q.mode === 'ongkos' ? 'neutral' : 'accent'}>
                                                    {q.mode === 'ongkos' ? 'Ongkos cetak' : 'Penawaran lengkap'}
                                                </Badge>
                                            </td>
                                            <td className="p-3 text-right font-semibold text-ink">{formatRp(q.total_price)}</td>
                                            <td className="p-3 text-right text-ink-secondary">
                                                {q.mode === 'ongkos' && q.payload_json.ongkos_per_component ? formatUnitPrice(q.unit_price) : formatRp(q.unit_price)} / {q.unit}
                                            </td>
                                            <td className="p-3 text-right">
                                                <div className="flex flex-wrap justify-end gap-1.5">
                                                    <Button size="sm" pill variant="tinted" onClick={() => openQuote(q)}>
                                                        Buka
                                                    </Button>
                                                    <a href={`/calculator/quotes/${q.id}/pdf`} target="_blank" rel="noreferrer">
                                                        <Button size="sm" pill variant="tinted">
                                                            <FileText size={13} />
                                                            <span>PDF</span>
                                                        </Button>
                                                    </a>
                                                    <Button size="sm" pill variant="secondary" onClick={() => router.post(`/calculator/quotes/${q.id}/to-invoice`)}>
                                                        <span>Buat Invoice</span>
                                                        <ArrowRight size={13} weight="bold" />
                                                    </Button>
                                                    <Button size="sm" pill variant="primary" onClick={() => router.post(`/calculator/quotes/${q.id}/to-spk`)}>
                                                        <span>Buat SPK</span>
                                                        <ArrowRight size={13} weight="bold" />
                                                    </Button>
                                                    <Button
                                                        size="icon"
                                                        variant="destructive"
                                                        aria-label="Hapus penawaran"
                                                        onClick={() => router.delete(`/calculator/quotes/${q.id}`, { preserveScroll: true })}
                                                    >
                                                        <Trash size={14} />
                                                    </Button>
                                                </div>
                                            </td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    )}
                </Card>
            )}

            {/* VIEW 2 & 3: EDITOR LENGKAP / ONGKOS */}
            {(view === 'lengkap' || view === 'ongkos') && (
                <div className="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
                    <div className="flex flex-col gap-4">
                        <Card className="p-5 sm:p-6">
                            <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                                <h2 className="text-[16px] font-semibold tracking-[-0.02em] text-ink">
                                    {mode === 'lengkap' ? 'Penawaran Lengkap (Terima Jadi)' : 'Ongkos Cetak Tanpa Kertas (Broker)'}
                                </h2>
                                {modePresets.length > 0 && (
                                    <Select
                                        defaultValue=""
                                        onChange={(e) => {
                                            if (e.target.value) applyPreset(e.target.value);
                                            e.target.value = '';
                                        }}
                                        className="h-9 w-auto min-w-[200px] text-[12.5px]"
                                    >
                                        <option value="">Terapkan preset tarif...</option>
                                        {modePresets.map((p) => (
                                            <option key={p.id} value={p.id}>
                                                {p.name}
                                                {p.is_default ? ' (Default)' : ''}
                                            </option>
                                        ))}
                                    </Select>
                                )}
                            </div>
                            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Nama pekerjaan *</span>
                                    <Input
                                        value={nama}
                                        onChange={(e) => setNama(e.target.value)}
                                        placeholder="Contoh: Buku Natal 120 Hal"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Pelanggan</span>
                                    <Input value={pelanggan} onChange={(e) => setPelanggan(e.target.value)} />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Telepon / WA</span>
                                    <Input
                                        value={telepon}
                                        onChange={(e) => setTelepon(e.target.value)}
                                        placeholder="08xxxxxxxxxx"
                                    />
                                </label>
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Satuan produk *</span>
                                    <Input value={satuan} onChange={(e) => setSatuan(e.target.value)} />
                                </label>
                                {mode === 'lengkap' && (
                                    <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                        <span>Oplah *</span>
                                        <NumericInput
                                            value={oplah}
                                            onValueChange={(val) => setOplah(val)}
                                        />
                                    </label>
                                )}
                                {!perComponentPricing && <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Markup (%)</span>
                                    <NumericInput
                                        allowDecimal
                                        value={persen}
                                        onValueChange={(val) => setPersen(val)}
                                    />
                                </label>}
                                {!perComponentPricing && <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Diskon (Rp)</span>
                                    <NumericInput
                                        value={diskon}
                                        onValueChange={(val) => setDiskon(val)}
                                    />
                                </label>}
                                <label className="flex flex-col gap-1 text-[12.5px] font-medium text-ink">
                                    <span>Pembulatan unit</span>
                                    <Select value={bulat} onChange={(e) => setBulat(Number(e.target.value))}>
                                        <option value={0}>Tanpa pembulatan</option>
                                        <option value={100}>Ke atas Rp 100</option>
                                        <option value={500}>Ke atas Rp 500</option>
                                        <option value={1000}>Ke atas Rp 1.000</option>
                                    </Select>
                                </label>
                            </div>
                        </Card>

                        {mode === 'lengkap' ? (
                            <>
                                <Card className="p-5 sm:p-6">
                                    <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-[15px] font-semibold tracking-[-0.015em] text-ink">Kertas, Plat, &amp; Cetak Isi</h3>
                                        {papers.length > 0 && (
                                            <Select
                                                defaultValue=""
                                                onChange={(e) => applyPaper('isi', e.target.value)}
                                                className="h-9 w-auto min-w-[200px] text-[12.5px]"
                                            >
                                                <option value="">Pakai kertas tersimpan...</option>
                                                {papers.map((p) => (
                                                    <option key={p.id} value={p.id}>
                                                        {p.name} ({p.gsm} gsm)
                                                    </option>
                                                ))}
                                            </Select>
                                        )}
                                    </div>
                                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                                        {[
                                            ['bahan', 'Set bahan (oplah + insip)'],
                                            ['halaman', 'Halaman isi'],
                                            ['perLembar', 'Hal / lembar'],
                                            ['up', 'Up / plano'],
                                            ['perLembarPlat', 'Hal / lembar (Plat)'],
                                            ['plat', 'Jumlah plat'],
                                            ['hargaPlat', 'Harga / plat'],
                                            ['cetak', 'Ongkos cetak'],
                                            ['druk', 'Tarif druk'],
                                            ['pengurang', 'Pengurang druk'],
                                        ].map(([k, lbl]) => (
                                            <label key={k} className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>{lbl}</span>
                                                <NumericInput
                                                    allowDecimal
                                                    placeholder={k === 'perLembarPlat' ? 'Ikuti Hal / lembar' : undefined}
                                                    value={fields[k] ?? 0}
                                                    onValueChange={(val) => setFields({ ...fields, [k]: val })}
                                                />
                                            </label>
                                        ))}
                                        <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                            <span>Total Bahan Kertas</span>
                                            <Input readOnly className="tabular-nums" value={hasil.totalBahanKertas.toLocaleString('id-ID', { maximumFractionDigits: 6 })} />
                                        </label>
                                    </div>
                                    <div className="mt-4 grid grid-cols-2 gap-3 border-t border-hairline pt-4 sm:grid-cols-4">
                                        {[
                                            ['panjang', 'Plano P (cm)'],
                                            ['lebar', 'Plano L (cm)'],
                                            ['gsm', 'Gramasi (gsm)'],
                                            ['harga', 'Harga (Rp/kg)'],
                                        ].map(([k, lbl]) => (
                                            <label key={k} className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>{lbl}</span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={isi[k] ?? 0}
                                                    onValueChange={(val) => setIsi({ ...isi, [k]: val })}
                                                />
                                            </label>
                                        ))}
                                    </div>
                                </Card>

                                <Card className="p-5 sm:p-6">
                                    <div className="mb-3.5 flex flex-wrap items-center justify-between gap-2">
                                        <h3 className="text-[15px] font-semibold tracking-[-0.015em] text-ink">Kertas, Plat, &amp; Cetak Cover</h3>
                                        {papers.length > 0 && (
                                            <Select
                                                defaultValue=""
                                                onChange={(e) => applyPaper('cover', e.target.value)}
                                                className="h-9 w-auto min-w-[200px] text-[12.5px]"
                                            >
                                                <option value="">Pakai kertas tersimpan...</option>
                                                {papers.map((p) => (
                                                    <option key={p.id} value={p.id}>
                                                        {p.name} ({p.gsm} gsm)
                                                    </option>
                                                ))}
                                            </Select>
                                        )}
                                    </div>
                                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                        {[
                                            ['cover', 'Jumlah bahan cover'],
                                            ['perCover', 'Up / plano cover'],
                                            ['platCover', 'Jumlah plat cover'],
                                            ['hargaPlatCover', 'Harga / plat cover'],
                                            ['cetakCover', 'Ongkos cetak cover'],
                                            ['drukCover', 'Tarif druk cover'],
                                        ].map(([k, lbl]) => (
                                            <label key={k} className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>{lbl}</span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={fields[k] ?? 0}
                                                    onValueChange={(val) => setFields({ ...fields, [k]: val })}
                                                />
                                            </label>
                                        ))}
                                    </div>
                                    <div className="mt-4 grid grid-cols-2 gap-3 border-t border-hairline pt-4 sm:grid-cols-4">
                                        {[
                                            ['panjang', 'Plano P (cm)'],
                                            ['lebar', 'Plano L (cm)'],
                                            ['gsm', 'Gramasi (gsm)'],
                                            ['harga', 'Harga (Rp/kg)'],
                                        ].map(([k, lbl]) => (
                                            <label key={k} className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>{lbl}</span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={cover[k] ?? 0}
                                                    onValueChange={(val) => setCover({ ...cover, [k]: val })}
                                                />
                                            </label>
                                        ))}
                                    </div>
                                </Card>

                                <Card className="p-5 sm:p-6">
                                    <h3 className="mb-3.5 text-[15px] font-semibold tracking-[-0.015em] text-ink">
                                        Finishing &amp; Pengiriman
                                    </h3>
                                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                        {[
                                            ['faktor', 'Faktor lipat'],
                                            ['tarifLipat', 'Tarif lipat'],
                                            ['tetap', 'Biaya tetap lipat'],
                                            ['tinggi', 'Tinggi bending (cm)'],
                                            ['tebal', 'Tebal buku (cm)'],
                                            ['bending', 'Tarif bending'],
                                            ['tinggiWrap', 'Tinggi wrapping (cm)'],
                                            ['wrapping', 'Tarif wrapping'],
                                            ['kirim', 'Biaya kirim (Rp)'],
                                        ].map(([k, lbl]) => (
                                            <label key={k} className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>{lbl}</span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={fields[k] ?? 0}
                                                    onValueChange={(val) => setFields({ ...fields, [k]: val })}
                                                />
                                            </label>
                                        ))}
                                    </div>
                                    <p className="mt-2.5 text-[12px] text-ink-tertiary">
                                        Biaya <strong className="font-medium text-ink-secondary">Komplit</strong> dihitung otomatis sebesar ½ dari biaya Lipat.
                                    </p>
                                </Card>
                            </>
                        ) : (
                            <>
                                <Card className="p-5 sm:p-6">
                                    <div className="mb-3.5 flex items-center justify-between">
                                        <h3 className="text-[15px] font-semibold tracking-[-0.015em] text-ink">Model Plat &amp; Ongkos</h3>
                                        <Button
                                            size="sm"
                                            pill
                                            variant="tinted"
                                            onClick={() =>
                                                setPlats([
                                                    ...plats,
                                                    {
                                                        nama: '', oplah: 1000, plat: 4, set: 1, harga: 37000, cetak: 60000, lipat: 0, tarif: 10, owner: 'reda',
                                                        ...(perComponentPricing ? { unit_plat: '2/2', plat: 0, druk: plats[0]?.druk ?? 0, potong: plats[0]?.potong ?? 0, persen: plats[0]?.persen ?? 0 } : {}),
                                                    },
                                                ])
                                            }
                                        >
                                            <Plus size={14} weight="bold" />
                                            <span>Model</span>
                                        </Button>
                                    </div>
                                    <div className="flex flex-col gap-3">
                                        {plats.map((p, i) => (
                                            <CardInset key={i} className="p-3.5">
                                                <div className="mb-2.5 flex items-center justify-between gap-2">
                                                    <span className="text-[12px] font-semibold text-ink">Model #{i + 1}</span>
                                                    {plats.length > 1 && (
                                                        <Button
                                                            size="icon"
                                                            variant="destructive"
                                                            aria-label={`Hapus model ${i + 1}`}
                                                            onClick={() => setPlats(plats.filter((_, idx) => idx !== i))}
                                                        >
                                                            <Trash size={14} />
                                                        </Button>
                                                    )}
                                                </div>
                                                <label className="mb-2.5 flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                    <span>Nama model (opsional, tampil di invoice)</span>
                                                    <Input
                                                        value={String(p.nama ?? '')}
                                                        onChange={(e) =>
                                                            setPlats(
                                                                plats.map((row, idx) => (idx === i ? { ...row, nama: e.target.value } : row)),
                                                            )
                                                        }
                                                        placeholder="Contoh: Box Natal Merah"
                                                    />
                                                </label>
                                                <div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                                    {perComponentPricing && (
                                                        <>
                                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                                <span>Unit plat</span>
                                                                <Select
                                                                    value={p.unit_plat_choice ?? (plateUnits.includes(String(p.unit_plat)) ? p.unit_plat : p.unit_plat ? 'custom' : '')}
                                                                    onChange={(e) =>
                                                                        setPlats(plats.map((row, idx) => idx === i ? {
                                                                            ...row, unit_plat_choice: e.target.value,
                                                                            unit_plat: e.target.value === 'custom' ? '' : e.target.value, plat: 0,
                                                                        } : row))
                                                                    }
                                                                >
                                                                    <option value="" disabled>Pilih unit plat</option>
                                                                    {plateUnits.map((unit) => <option key={unit} value={unit}>{unit}</option>)}
                                                                    <option value="custom">Kustom</option>
                                                                </Select>
                                                            </label>
                                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                                <span>Plat / keteran</span>
                                                                <Input value={platesPerSet(p)} readOnly />
                                                            </label>
                                                            {(p.unit_plat_choice === 'custom' || (p.unit_plat && !plateUnits.includes(String(p.unit_plat)))) && (
                                                                <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                                    <span>Unit plat kustom</span>
                                                                    <Input
                                                                        placeholder="Contoh: 6/2"
                                                                        maxLength={40}
                                                                        value={p.unit_plat ?? ''}
                                                                        onChange={(e) =>
                                                                            setPlats(plats.map((row, idx) => idx === i ? {
                                                                                ...row, unit_plat_choice: 'custom', unit_plat: e.target.value, plat: 0,
                                                                            } : row))
                                                                        }
                                                                    />
                                                                </label>
                                                            )}
                                                        </>
                                                    )}
                                                    {[
                                                        ['oplah', 'Oplah'],
                                                        ...(!perComponentPricing ? [['plat', 'Plat / keteran']] : []),
                                                        ['set', 'Jml keteran'],
                                                        ['harga', 'Harga plat'],
                                                        ['cetak', 'Ongkos cetak'],
                                                        ['lipat', 'Faktor lipat'],
                                                        ['tarif', 'Tarif lipat'],
                                                        ...(perComponentPricing ? [
                                                            ['druk', 'Tarif druk (>1.000)'],
                                                            ['berat', 'Berat potong (kg)'],
                                                            ['potong', 'Tarif potong (Rp/kg)'],
                                                            ['persen', 'Margin (%)'],
                                                            ['diskon', 'Diskon (Rp)'],
                                                        ] : []),
                                                    ].map(([k, lbl]) => (
                                                        <label key={k} className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                            <span>{lbl}</span>
                                                            <NumericInput
                                                                allowDecimal={perComponentPricing && ['harga', 'cetak', 'tarif', 'druk', 'berat', 'potong', 'persen', 'diskon'].includes(k)}
                                                                value={Number(p[k] ?? 0)}
                                                                onValueChange={(val) =>
                                                                    setPlats(
                                                                        plats.map((row, idx) =>
                                                                            idx === i ? { ...row, [k]: val } : row,
                                                                        ),
                                                                    )
                                                                }
                                                            />
                                                        </label>
                                                    ))}
                                                    <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                        <span>Penyedia plat</span>
                                                        <Select
                                                            value={String(p.owner ?? 'reda')}
                                                            onChange={(e) =>
                                                                setPlats(
                                                                    plats.map((row, idx) => (idx === i ? { ...row, owner: e.target.value } : row)),
                                                                )
                                                            }
                                                        >
                                                            <option value="reda">Reda Printing</option>
                                                            <option value="customer">Pelanggan</option>
                                                        </Select>
                                                    </label>
                                                </div>
                                            </CardInset>
                                        ))}
                                    </div>
                                </Card>

                                {!perComponentPricing && <Card className="p-5 sm:p-6">
                                    <h3 className="mb-3.5 text-[15px] font-semibold tracking-[-0.015em] text-ink">Druk &amp; Potong</h3>
                                    <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                        {[
                                            ['druk', 'Tarif druk (>1.000)'],
                                            ['berat', 'Berat potong (kg)'],
                                            ['potong', 'Tarif potong (Rp/kg)'],
                                        ].map(([k, lbl]) => (
                                            <label key={k} className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>{lbl}</span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={fields[k] ?? 0}
                                                    onValueChange={(val) => setFields({ ...fields, [k]: val })}
                                                />
                                            </label>
                                        ))}
                                    </div>
                                </Card>}
                            </>
                        )}

                        {/* Extra Costs */}
                        <Card className="p-5 sm:p-6">
                            <div className="mb-3 flex items-center justify-between gap-2">
                                <h3 className="text-[15px] font-semibold tracking-[-0.015em] text-ink">Biaya Tambahan</h3>
                                <Button
                                    size="sm"
                                    pill
                                    variant="tinted"
                                    onClick={() => setExtra([...extra, { nama: '', qty: 1, harga: 0 }])}
                                >
                                    <Plus size={14} weight="bold" />
                                    <span>Tambah Biaya</span>
                                </Button>
                            </div>
                            {extra.length === 0 ? (
                                <p className="text-[13px] text-ink-tertiary">
                                    Belum ada biaya tambahan (mis. laminasi, pond, poly, packing).
                                </p>
                            ) : (
                                <div className="flex flex-col gap-2.5">
                                    {extra.map((item, i) => (
                                        <CardInset key={i} className="grid grid-cols-1 items-end gap-2.5 p-3 sm:grid-cols-[minmax(0,1fr)_100px_140px_auto]">
                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>Nama biaya</span>
                                                <Input
                                                    value={item.nama}
                                                    placeholder="Contoh: Laminasi Doff"
                                                    onChange={(e) =>
                                                        setExtra(extra.map((row, idx) => (idx === i ? { ...row, nama: e.target.value } : row)))
                                                    }
                                                />
                                            </label>
                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>Qty</span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={item.qty}
                                                    onValueChange={(val) =>
                                                        setExtra(extra.map((row, idx) => (idx === i ? { ...row, qty: val } : row)))
                                                    }
                                                />
                                            </label>
                                            <label className="flex flex-col gap-1 text-[12px] font-medium text-ink-secondary">
                                                <span>Harga (Rp)</span>
                                                <NumericInput
                                                    allowDecimal
                                                    value={item.harga}
                                                    onValueChange={(val) =>
                                                        setExtra(extra.map((row, idx) => (idx === i ? { ...row, harga: val } : row)))
                                                    }
                                                />
                                            </label>
                                            <Button
                                                size="icon"
                                                variant="destructive"
                                                aria-label="Hapus biaya tambahan"
                                                onClick={() => setExtra(extra.filter((_, idx) => idx !== i))}
                                            >
                                                <Trash size={14} />
                                            </Button>
                                        </CardInset>
                                    ))}
                                </div>
                            )}
                        </Card>

                        {/* Save as Preset */}
                        <Card className="p-5">
                            <h3 className="mb-2.5 text-[14px] font-semibold text-ink">Simpan Tarif sebagai Preset</h3>
                            <div className="flex flex-wrap items-center gap-2.5">
                                <Input
                                    value={presetName}
                                    onChange={(e) => setPresetName(e.target.value)}
                                    placeholder="Contoh: Standar Buku BW"
                                    className="min-w-[200px] flex-1"
                                />
                                <label className="inline-flex cursor-pointer items-center gap-1.5 text-[13px] text-ink-secondary">
                                    <input
                                        type="checkbox"
                                        checked={presetDefault}
                                        onChange={(e) => setPresetDefault(e.target.checked)}
                                        className="h-4 w-4 rounded accent-[var(--accent)]"
                                    />
                                    <span>Default</span>
                                </label>
                                <Button variant="secondary" pill onClick={savePreset}>
                                    Simpan Preset
                                </Button>
                            </div>
                        </Card>
                    </div>

                    {/* Right Sticky Contrast Summary Card */}
                    <aside className="sticky top-4 rounded-[var(--radius-card)] bg-ink p-5 text-canvas shadow-[var(--shadow-dialog)]">
                        <div className="flex items-center justify-between text-[11.5px] font-semibold tracking-[0.04em] uppercase opacity-75">
                            <span>HASIL PERHITUNGAN</span>
                            <span className="h-2 w-2 rounded-full bg-accent" />
                        </div>

                        <div className="mt-3.5 space-y-1.5 text-[13px] tabular-nums">
                            <div className="flex justify-between">
                                <span className="opacity-75">Biaya produksi</span>
                                <strong className="font-semibold">{formatRp(hasil.biaya)}</strong>
                            </div>
                            <div className="flex justify-between">
                                <span className="opacity-75">{perComponentPricing ? 'Keuntungan' : `Keuntungan (${persen}%)`}</span>
                                <strong className="font-semibold text-success">{formatRp(hasil.gain)}</strong>
                            </div>
                            <div className="flex justify-between">
                                <span className="opacity-75">Diskon</span>
                                <strong className="font-semibold">{formatRp(hasil.discount)}</strong>
                            </div>
                        </div>

                        <div className="mt-4 border-t border-canvas/15 pt-3.5 tabular-nums">
                            <div className="text-[11px] font-medium tracking-[0.04em] uppercase opacity-70">TOTAL PENAWARAN</div>
                            <div className="mt-0.5 text-[28px] leading-tight font-semibold tracking-[-0.03em]">{formatRp(hasil.total)}</div>
                            <div className="mt-2 inline-flex rounded-full bg-accent px-3 py-1 text-[12px] font-semibold text-accent-fg">
                                {perComponentPricing ? formatUnitPrice(hasil.unit) : formatRp(hasil.unit)} / {satuan || 'unit'}
                            </div>
                        </div>

                        <details className="mt-4 rounded-[14px] bg-canvas/10 p-3 text-[12.5px]">
                            <summary className="cursor-pointer font-medium">Rincian pos biaya ({hasil.lines.length})</summary>
                            <div className="mt-2 space-y-1 opacity-85 tabular-nums">
                                {hasil.lines.map((l, i) => (
                                    <div key={i} className="flex justify-between gap-2">
                                        <span className="truncate">{l.name}</span>
                                        <span className="shrink-0 font-semibold">{formatRp(l.total)}</span>
                                    </div>
                                ))}
                            </div>
                        </details>

                        <button
                            type="button"
                            disabled={saving}
                            onClick={saveQuote}
                            className="focus-ring mt-4 flex h-11 w-full cursor-pointer items-center justify-center rounded-full bg-canvas px-5 text-[14px] font-semibold text-ink transition-transform hover:opacity-90 active:scale-[0.97] disabled:opacity-50"
                        >
                            {saving ? 'Menyimpan...' : editingQuoteId ? 'Perbarui Penawaran' : 'Hitung & Simpan Penawaran'}
                        </button>
                    </aside>
                </div>
            )}

            {/* VIEW 4: PRESETS */}
            {view === 'presets' && (
                <Card className="p-5 sm:p-6">
                    <h2 className="mb-3.5 text-[17px] font-semibold tracking-[-0.02em] text-ink">Preset Tarif ({presets.length})</h2>
                    {presets.length === 0 ? (
                        <p className="text-[13.5px] text-ink-tertiary">Belum ada preset tarif. Simpan preset dari tab Hitung Baru atau Ongkos Cetak.</p>
                    ) : (
                        <div className="flex flex-col gap-2">
                            {presets.map((p) => (
                                <CardInset key={p.id} className="flex items-center justify-between px-4 py-3 text-[13px]">
                                    <div>
                                        <div className="flex items-center gap-2">
                                            <span className="font-semibold text-ink">{p.name}</span>
                                            {p.is_default && <Badge tone="success">Default</Badge>}
                                        </div>
                                        <div className="text-[12px] text-ink-tertiary">
                                            {p.mode === 'ongkos' ? 'Ongkos cetak' : 'Penawaran lengkap'}
                                        </div>
                                    </div>
                                    <Button
                                        size="sm"
                                        pill
                                        variant="destructive"
                                        onClick={() => router.delete(`/calculator/presets/${p.id}`, { preserveScroll: true })}
                                    >
                                        Hapus
                                    </Button>
                                </CardInset>
                            ))}
                        </div>
                    )}
                </Card>
            )}

            {/* VIEW 5: DAFTAR KERTAS */}
            {view === 'papers' && (
                <Card className="p-5 sm:p-6">
                    <h2 className="mb-3.5 text-[17px] font-semibold tracking-[-0.02em] text-ink">Daftar Kertas ({papers.length})</h2>
                    <CardInset className="mb-4 p-4">
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                paperForm.post('/calculator/papers', {
                                    preserveScroll: true,
                                    onSuccess: () => {
                                        toast.success('Kertas ditambahkan.');
                                        paperForm.reset('name');
                                    },
                                });
                            }}
                            className="grid grid-cols-2 gap-2.5 sm:grid-cols-6"
                        >
                            <Input
                                required
                                value={paperForm.data.name}
                                onChange={(e) => paperForm.setData('name', e.target.value)}
                                placeholder="Nama kertas (mis. HVS 70gr)"
                                className="col-span-2"
                            />
                            <NumericInput
                                allowDecimal
                                required
                                value={paperForm.data.length_cm}
                                onValueChange={(val) => paperForm.setData('length_cm', val > 0 ? String(val) : '')}
                                placeholder="P (cm)"
                            />
                            <NumericInput
                                allowDecimal
                                required
                                value={paperForm.data.width_cm}
                                onValueChange={(val) => paperForm.setData('width_cm', val > 0 ? String(val) : '')}
                                placeholder="L (cm)"
                            />
                            <NumericInput
                                allowDecimal
                                required
                                value={paperForm.data.gsm}
                                onValueChange={(val) => paperForm.setData('gsm', val > 0 ? String(val) : '')}
                                placeholder="GSM"
                            />
                            <div className="flex gap-2">
                                <NumericInput
                                    required
                                    value={paperForm.data.price_per_kg}
                                    onValueChange={(val) => paperForm.setData('price_per_kg', val > 0 ? String(val) : '')}
                                    placeholder="Rp/kg"
                                />
                                <Button type="submit" size="icon" variant="primary" aria-label="Tambah kertas">
                                    <Plus size={16} weight="bold" />
                                </Button>
                            </div>
                        </form>
                    </CardInset>

                    <div className="flex flex-col gap-2">
                        {papers.map((p) => (
                            <CardInset key={p.id} className="flex items-center justify-between px-4 py-3 text-[13px] tabular-nums">
                                <div>
                                    <div className="font-semibold text-ink">{p.name}</div>
                                    <div className="text-[12px] text-ink-tertiary">
                                        {p.length_cm} × {p.width_cm} cm · {p.gsm} gsm
                                    </div>
                                </div>
                                <div className="flex items-center gap-3">
                                    <span className="font-semibold text-ink">{formatRp(p.price_per_kg)} / kg</span>
                                    <Button
                                        size="sm"
                                        pill
                                        variant="destructive"
                                        onClick={() => router.delete(`/calculator/papers/${p.id}`, { preserveScroll: true })}
                                    >
                                        Hapus
                                    </Button>
                                </div>
                            </CardInset>
                        ))}
                    </div>
                </Card>
            )}
        </BentoLayout>
    );
}
