<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>Invoice {{ $order->job_no }}</title>
    <style>
    @page {
        size: A4 portrait;
        margin: 12mm;
    }

    body {
        font-family: DejaVu Sans, Arial, sans-serif;
        font-size: 9pt;
        color: #111;
        line-height: 1.3;
        margin: 0;
    }

    h1 {
        font-size: 18pt;
        margin: 0 0 8px;
        text-align: right;
        letter-spacing: 0.5px;
    }

    table {
        width: 100%;
        border-collapse: collapse;
    }

    .head td {
        vertical-align: top;
    }

    .meta td {
        padding: 1.5pt 3pt 1.5pt 0;
        font-size: 8.5pt;
    }

    .b {
        font-weight: bold;
    }

    .r {
        text-align: right;
    }

    .c {
        text-align: center;
    }

    .items {
        margin-top: 12px;
    }

    .items th {
        border-bottom: 1.5pt solid #111;
        padding: 5pt 4pt;
        text-align: left;
        font-size: 8.5pt;
    }

    .items td {
        border-bottom: 0.5pt solid #ccc;
        padding: 5pt 4pt;
        vertical-align: top;
        font-size: 8.5pt;
    }

    .totals {
        width: 220pt;
        margin: 10pt 0 0 auto;
    }

    .totals td {
        padding: 2.5pt 4pt;
        font-size: 8.5pt;
    }

    .rule td {
        border-top: 1pt solid #111;
        padding-top: 4pt;
    }

    .footer {
        margin-top: 14pt;
        page-break-inside: avoid;
    }

    .sig-grid {
        margin-top: 16pt;
        page-break-inside: avoid;
    }

    .sig-col {
        width: 50%;
        text-align: center;
        vertical-align: bottom;
        padding: 0 18pt;
    }

    .sig-line {
        border-top: 0.75pt solid #111;
        margin-top: 4pt;
        padding-top: 3pt;
    }

    .formula {
        font-size: 7.5pt;
        color: #555;
    }

    .stamp {
        display: inline-block;
        border: 1.5pt solid #1b6e42;
        color: #1b6e42;
        padding: 2pt 8pt;
        font-weight: bold;
        font-size: 10pt;
        margin-bottom: 6pt;
    }

    .small {
        font-size: 8pt;
        color: #444;
        margin: 2pt 0;
    }
    </style>
</head>

<body>
    <h1>INVOICE</h1>

    <table class="head">
        <tr>
            <td style="width: 53%; padding-right: 12pt;">
                <table>
                    <tr>
                        @if(file_exists($logoPath))
                        <td style="width: 48pt; padding-right: 8pt;">
                            <img src="{{ $logoPath }}" alt="Logo" style="width: 46pt; height: 46pt;">
                        </td>
                        @endif
                        <td>
                            <div class="b" style="font-size: 11pt;">{{ $info['Nama_Usaha'] ?? 'Reda Printing' }}</div>
                            <div>{{ $info['Alamat'] ?? '' }}</div>
                            @if(!empty($info['Telepon']))<div>Telp/WA {{ $info['Telepon'] }}</div>@endif
                            @if(!empty($info['Email']))<div>{{ $info['Email'] }}</div>@endif
                        </td>
                    </tr>
                </table>
            </td>
            <td>
                <table class="meta">
                    <tr>
                        <td class="b" style="width: 78pt;">No. Invoice</td>
                        <td style="width: 6pt;">:</td>
                        <td class="b">{{ $order->job_no }}</td>
                    </tr>
                    <tr>
                        <td class="b">Kepada Yth</td>
                        <td>:</td>
                        <td class="b">{{ $order->customer_name }}</td>
                    </tr>
                    @if($order->customer_phone)<tr>
                        <td class="b">Kontak</td>
                        <td>:</td>
                        <td>{{ $order->customer_phone }}</td>
                    </tr>@endif
                    @if($order->customer?->address)<tr>
                        <td class="b">Alamat</td>
                        <td>:</td>
                        <td>{{ $order->customer->address }}</td>
                    </tr>@endif
                    <tr>
                        <td class="b">Tanggal</td>
                        <td>:</td>
                        <td>{{ ($order->invoice_date ?? now())->format('d/m/Y') }}</td>
                    </tr>
                    @if($order->due_date)<tr>
                        <td class="b">Jatuh tempo</td>
                        <td>:</td>
                        <td>{{ $order->due_date->format('d/m/Y') }}</td>
                    </tr>@endif
                    <tr>
                        <td class="b">Pekerjaan</td>
                        <td>:</td>
                        <td>{{ $order->title }}</td>
                    </tr>
                    @if($order->quantity_count)<tr>
                        <td class="b">Oplah</td>
                        <td>:</td>
                        <td>{{ number_format($order->quantity_count, 0, ',', '.') }}{{ $order->quantity_unit ? ' '.$order->quantity_unit : '' }}</td>
                    </tr>@endif
                    @php
                        $modelItems = $order->invoiceItems->where('item_type', 'Model');
                        $modelCount = $modelItems->count();
                        $totalModelPlates = (int) round($modelItems->sum('qty'));
                    @endphp
                    @if($modelCount > 0)<tr>
                        <td class="b">Komponen plat</td>
                        <td>:</td>
                        <td>{{ $modelCount }} model &middot; {{ number_format($totalModelPlates, 0, ',', '.') }} plat</td>
                    </tr>@endif
                </table>
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
            <tr>
                <th class="c" style="width: 6%;">No</th>
                <th>Deskripsi</th>
                <th class="r" style="width: 14%;">Jumlah</th>
                <th class="r" style="width: 18%;">Harga</th>
                <th class="r" style="width: 19%;">Sub total</th>
            </tr>
        </thead>
        <tbody>
            @php $no = 1; @endphp
            @foreach($order->invoiceItems as $it)
            @if($it->item_type === 'Lipat')
            @php
            $q = (float) $it->qty;
            $k = max(1, (int) ($it->folds ?? 1));
            $fix = (int) round($it->unit_price);
            $druk = (int) $it->subtotal - $fix;
            $sisaLbr = max(0, $q - $lipatBatas);
            @endphp
            <tr>
                <td class="c">{{ $no++ }}</td>
                <td>{{ $it->description }} {{ $k }}x - fix cost {{ number_format(min($q, $lipatBatas), 0, ',', '.') }}
                    lembar</td>
                <td class="r">1</td>
                <td class="r">Rp {{ number_format($fix, 0, ',', '.') }}</td>
                <td class="r">Rp {{ number_format($fix, 0, ',', '.') }}</td>
            </tr>
            @if($druk > 0 && $sisaLbr > 0)
            <tr>
                <td class="c">{{ $no++ }}</td>
                <td>Druk lipat {{ $k }}x ({{ number_format($sisaLbr, 0, ',', '.') }} lembar)</td>
                <td class="r">{{ number_format($k * $sisaLbr, 0, ',', '.') }}</td>
                <td class="r">Rp {{ number_format($druk / ($k * $sisaLbr), 0, ',', '.') }}</td>
                <td class="r">Rp {{ number_format($druk, 0, ',', '.') }}</td>
            </tr>
            @endif
            @else
            <tr>
                <td class="c">{{ $no++ }}</td>
                <td>
                    <span class="b">{{ $it->description }}</span>
                    @if(!empty($it->formula_text))
                    <br><span class="formula">{{ $it->formula_text }}</span>
                    @endif
                </td>
                <td class="r">{{ number_format($it->qty, 0, ',', '.') }}{{ $it->unit ? ' '.$it->unit : '' }}</td>
                <td class="r">Rp {{ number_format($it->unit_price, 0, ',', '.') }}</td>
                <td class="r">Rp {{ number_format($it->subtotal, 0, ',', '.') }}</td>
            </tr>
            @endif
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td class="b r">Subtotal</td>
            <td class="r">Rp {{ number_format($order->subtotal, 0, ',', '.') }}</td>
        </tr>
        @if($order->extra_cost > 0)
        <tr>
            <td class="b r">Biaya tambahan</td>
            <td class="r">Rp {{ number_format($order->extra_cost, 0, ',', '.') }}</td>
        </tr>
        @endif
        <tr>
            <td class="b r">Diskon</td>
            <td class="r">{{ $order->discount > 0 ? '- Rp '.number_format($order->discount, 0, ',', '.') : 'Rp 0' }}
            </td>
        </tr>
        <tr>
            <td class="b r">PPN {{ $order->ppn_percent }}%</td>
            <td class="r">Rp {{ number_format($ppnRp, 0, ',', '.') }}</td>
        </tr>
        <tr class="rule">
            <td class="b r">TOTAL</td>
            <td class="b r">Rp {{ number_format($order->total, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td class="b r">DP / Sudah dibayar</td>
            <td class="r">Rp {{ number_format($order->paid, 0, ',', '.') }}</td>
        </tr>
        <tr class="rule">
            <td class="b r">SISA TAGIHAN</td>
            <td class="b r">Rp {{ number_format($order->remaining, 0, ',', '.') }}</td>
        </tr>
    </table>

    <div class="footer">
        @if($order->remaining <= 0 && $order->total > 0)
            <div class="stamp">LUNAS</div>
        @endif
        @if(!empty($info['Rekening']))
            <div class="b">Transfer ke: {{ $info['Rekening'] }}</div>
        @endif
        @if(!empty($info['Syarat_Bayar']))<p class="small">{{ $info['Syarat_Bayar'] }}</p>@endif
        @if(!empty($info['Toleransi']))<p class="small">{{ $info['Toleransi'] }}</p>@endif
    </div>

    <table class="sig-grid">
        <tr>
            <td class="sig-col">
                <div>Hormat kami,</div>
                @if(!empty($signaturePath) && is_file($signaturePath))
                    <div style="margin: 4pt 0 2pt 0;">
                        <img src="{{ $signaturePath }}" alt="Tanda tangan" style="width: 96pt; height: auto;">
                    </div>
                @else
                    <div style="height: 44pt;"></div>
                @endif
                <div class="sig-line b">{{ $info['Penandatangan'] ?? ($info['Nama_Usaha'] ?? 'Reda Printing') }}</div>
            </td>
            <td class="sig-col">
                <div>Diterima oleh,</div>
                <div style="height: 48pt;"></div>
                <div class="sig-line b">{{ $order->customer_name }}</div>
            </td>
        </tr>
    </table>
</body>

</html>