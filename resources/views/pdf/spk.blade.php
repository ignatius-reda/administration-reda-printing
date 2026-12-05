<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="utf-8">
    <title>SPK {{ $order->job_no }}</title>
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
        font-size: 16pt;
        margin: 0;
        text-align: right;
        letter-spacing: 0.5px;
    }

    .subtitle {
        text-align: right;
        font-size: 8.5pt;
        color: #555;
        margin: 0 0 10px;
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
        margin-top: 10px;
    }

    .items th {
        border-bottom: 1.5pt solid #111;
        padding: 4pt;
        text-align: left;
        font-size: 8.5pt;
    }

    .items td {
        border-bottom: 0.5pt solid #ccc;
        padding: 4pt;
        vertical-align: top;
        font-size: 8.5pt;
    }

    .operator {
        margin-top: 16px;
        page-break-inside: avoid;
    }

    .operator table {
        margin-top: 6px;
        border: 0.8pt solid #222;
    }

    .operator th,
    .operator td {
        border: 0.6pt solid #555;
        padding: 5pt;
        font-size: 8.5pt;
    }

    .sig-row td {
        height: 34pt;
    }
    </style>
</head>

<body>
    <h1>SPK</h1>
    <p class="subtitle">SURAT PERINTAH KERJA</p>

    <table class="head">
        <tr>
            <td style="width: 52%; padding-right: 12pt;">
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
                            @if(!empty($info['Telepon']))
                            <div>Telp/WA {{ $info['Telepon'] }}</div>@endif
                            @if(!empty($info['Email']))
                            <div>{{ $info['Email'] }}</div>@endif
                        </td>
                    </tr>
                </table>
            </td>
            <td>
                <table class="meta">
                    <tr>
                        <td class="b" style="width: 78pt;">No. SPK</td>
                        <td style="width: 6pt;">:</td>
                        <td class="b">{{ $order->job_no }}</td>
                    </tr>
                    <tr>
                        <td class="b">Customer</td>
                        <td>:</td>
                        <td>{{ $order->customer_name }}</td>
                    </tr>
                    <tr>
                        <td class="b">Kontak</td>
                        <td>:</td>
                        <td>{{ $order->customer_phone ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="b">Tgl terima</td>
                        <td>:</td>
                        <td>{{ $order->entry_date?->format('d/m/Y') }}</td>
                    </tr>
                    <tr>
                        <td class="b">Target selesai</td>
                        <td>:</td>
                        <td class="b">{{ $order->deadline?->format('d/m/Y') ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="b">Diterima oleh</td>
                        <td>:</td>
                        <td>{{ $order->received_by ?: '-' }}</td>
                    </tr>
                    <tr>
                        <td class="b">Prioritas</td>
                        <td>:</td>
                        <td class="b">{{ $order->priority }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <p style="margin: 10pt 0 2pt;"><span class="b">Pekerjaan:</span> {{ $order->title }}</p>
    <p style="margin: 0 0 6pt; font-size: 8.5pt; color: #333;">
        Jenis: {{ $order->order_type }}
        @if($platTotal > 0) | Jumlah plat: {{ number_format($platTotal, 0, ',', '.') }} @endif
    </p>

    <table class="items">
        <thead>
            <tr>
                <th class="c" style="width: 5%;">No</th>
                <th style="width: 13%;">Jenis</th>
                <th style="width: 16%;">Judul / Rincian</th>
                <th style="width: 34%;">Spesifikasi</th>
                <th class="r" style="width: 9%;">Jumlah</th>
                <th style="width: 11%;">Mesin</th>
                <th style="width: 12%;">Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($order->details as $d)
            @php
            $specs = [];
            if ($d->paper_size)
            $specs[] = 'Ukuran: ' . $d->paper_size;
            if ($d->paper_type)
            $specs[] = 'Kertas: ' . $d->paper_type;
            if ($d->color)
            $specs[] = 'Warna: ' . $d->color;
            if ($d->banner_material)
            $specs[] = 'Bahan: ' . $d->banner_material;
            if ($d->length_m || $d->width_m)
            $specs[] = 'Dimensi: ' . ($d->length_m ?: 0) . ' x ' . ($d->width_m ?: 0) . ' m';
            if ($d->finishing)
            $specs[] = 'Finishing: ' . $d->finishing;
            $notes = [];
            if ($d->druk)
            $notes[] = 'Druk: ' . $d->druk;
            if ($d->notes)
            $notes[] = $d->notes;
            @endphp
            <tr>
                <td class="c">{{ $d->line_no }}</td>
                <td>{{ $d->print_type }}</td>
                <td>{{ $d->title ?: '-' }}</td>
                <td>{{ implode('; ', $specs) ?: '-' }}</td>
                <td class="r">{{ $d->quantity !== null ? number_format($d->quantity, 0, ',', '.') : '-' }}</td>
                <td>{{ $d->machine ?: '-' }}</td>
                <td>{{ implode('; ', $notes) ?: '-' }}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="c">Belum ada rincian.</td>
            </tr>
            @endforelse
        </tbody>
    </table>

    <div class="operator">
        <div class="b">Diisi oleh Operator</div>
        <table>
            <thead>
                <tr>
                    <th style="width: 22%;"></th>
                    <th class="c" style="width: 26%;">Terima</th>
                    <th class="c" style="width: 26%;">Mulai</th>
                    <th class="c" style="width: 26%;">Selesai</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td class="b">Tgl / Jam</td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
                <tr class="sig-row">
                    <td class="b">Tanda tangan</td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
                <tr>
                    <td class="b">Keterangan operator</td>
                    <td></td>
                    <td></td>
                    <td></td>
                </tr>
            </tbody>
        </table>
    </div>
</body>

</html>