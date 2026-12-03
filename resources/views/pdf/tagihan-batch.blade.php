<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Tagihan Batch #{{ $batch->id }} - {{ $batch->brand->nama_brand }}</title>
    <style>
        body {
            font-family: 'Helvetica', 'Arial', sans-serif;
            font-size: 12px;
            color: #1f2937;
        }

        h1 {
            font-size: 18px;
            margin: 0 0 4px 0;
        }

        .subtitle {
            color: #6b7280;
            margin: 0 0 16px 0;
        }

        table.info {
            width: 100%;
            margin-bottom: 16px;
        }

        table.info td {
            padding: 2px 0;
            vertical-align: top;
        }

        table.info td.label {
            width: 130px;
            color: #6b7280;
        }

        h2.invoice-heading {
            font-size: 13px;
            margin: 18px 0 6px 0;
            padding-bottom: 3px;
            border-bottom: 1px solid #d1d5db;
        }

        table.rincian {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 4px;
        }

        table.rincian th,
        table.rincian td {
            border: 1px solid #d1d5db;
            padding: 5px 8px;
            text-align: left;
        }

        table.rincian th {
            background-color: #f3f4f6;
        }

        table.rincian td.number,
        table.rincian th.number {
            text-align: right;
        }

        table.rincian td.center,
        table.rincian th.center {
            text-align: center;
        }

        table.rincian tfoot td {
            font-weight: bold;
            background-color: #f9fafb;
        }

        table.grand-total {
            width: 100%;
            border-collapse: collapse;
            margin-top: 12px;
        }

        table.grand-total td {
            border: 2px solid #1f2937;
            padding: 8px 10px;
            font-weight: bold;
            font-size: 13px;
        }

        table.grand-total td.number {
            text-align: right;
        }

        table.header-ctn {
            width: 100%;
        }

        table.header-ctn td {
            vertical-align: middle;
        }

        table.header-ctn td.logo,
        table.header-ctn td.logo-spacer {
            width: 70px;
        }

        table.header-ctn img {
            width: 48px;
        }

        table.header-ctn .invoice-title {
            text-align: center;
        }

        table.header-ctn h1 {
            font-size: 24px;
            letter-spacing: 2px;
            margin: 0;
        }

        table.header-ctn .subtitle {
            margin: 4px 0 0 0;
            text-align: center;
        }

        .header-rule {
            border: none;
            border-top: 2px solid #1f2937;
            margin: 12px 0 16px 0;
        }

        .status-box {
            width: 100%;
            margin: 16px 0;
            padding: 10px 14px;
            border-radius: 4px;
            font-weight: bold;
            font-size: 13px;
        }

        .status-box.lunas {
            background-color: #dcfce7;
            color: #166534;
        }

        .status-box.belum-lunas {
            background-color: #fef3c7;
            color: #92400e;
        }

        .signature-ctn {
            width: 100%;
            margin-top: 32px;
        }

        .signature-ctn td {
            width: 50%;
        }

        .signature-block {
            width: 220px;
            margin-left: auto;
            text-align: center;
        }

        .signature-block .signature-date {
            margin: 0 0 60px 0;
        }

        .signature-block .signature-name {
            margin: 0;
            padding-top: 4px;
            border-top: 1px solid #1f2937;
            font-weight: bold;
        }
    </style>
</head>
<body>
    {{-- Logo di-embed sebagai base64 (bukan path/URL) supaya tidak bergantung pada
         enable_remote/chroot dompdf -- lihat config/dompdf.php. --}}
    @php
        $logoBase64 = base64_encode(file_get_contents(public_path('images/logo.png')));

        // Accessor agregat (query jalan ulang tiap diakses) -- ditampung sekali di sini.
        $totalTagihan = $batch->total_tagihan_invoice;
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo">
                <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras">
            </td>
            <td class="invoice-title">
                <h1>TAGIHAN BATCH</h1>
                <p class="subtitle">Derras Konveksi &mdash; Tagihan Gabungan Beberapa Invoice</p>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    <table class="info">
        <tr>
            <td class="label">Batch</td>
            <td>: #{{ $batch->id }}</td>
            <td class="label">Tanggal Dibuat</td>
            <td>: {{ \Illuminate\Support\Carbon::parse($batch->tanggal_buat)->locale('id')->translatedFormat('d F Y') }}</td>
        </tr>
        <tr>
            <td class="label">Brand</td>
            <td>: {{ $batch->brand->nama_brand }}</td>
            <td class="label">Jumlah Invoice</td>
            <td>: {{ $batch->invoices->count() }} invoice</td>
        </tr>
    </table>

    @forelse ($batch->invoices as $invoice)
        {{-- subtotal_efektif (retur-aware, accessor InvoiceBrandDetail) dipakai di sini --
             BUKAN qty*harga_satuan mentah lagi. Dulu (sebelum fitur Retur Barang dibangun)
             qty*harga_satuan sama dengan subtotal_efektif untuk semua baris (belum ada
             retur sama sekali), jadi tidak pernah ketahuan beda. Setelah
             TagihanBrandRecord::getTotalTagihanInvoiceAttribute() didelegasikan penuh ke
             InvoiceBrand::getTotalNilaiTagihanAttribute() (yang SUDAH retur-aware), baris
             per-item di sini WAJIB ikut disesuaikan juga -- kalau tidak, jumlah baris yang
             dicetak tidak akan pernah cocok lagi dengan "TOTAL TAGIHAN BATCH" di bawah
             untuk invoice yang punya retur. --}}
        @php $subtotalInvoice = $invoice->total_nilai_tagihan; @endphp
        <h2 class="invoice-heading">
            Invoice {{ $invoice->nomor_tagihan }}
            &mdash; {{ \Illuminate\Support\Carbon::parse($invoice->tanggal_tagihan)->locale('id')->translatedFormat('d M Y') }}
        </h2>
        <table class="rincian">
            <thead>
                <tr>
                    <th class="center" style="width: 28px;">No</th>
                    <th>Artikel</th>
                    <th>Warna</th>
                    <th>Ukuran</th>
                    <th class="number">Qty</th>
                    <th class="number">Harga / pcs</th>
                    <th class="number">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->detail as $i => $detail)
                    <tr>
                        <td class="center">{{ $i + 1 }}</td>
                        <td>{{ $detail->artikelVariant->artikel->nama_artikel }}</td>
                        <td>{{ $detail->artikelVariant->warna?->nama_warna ?? '-' }}</td>
                        <td>{{ $detail->artikelVariant->ukuran->nama_ukuran }}</td>
                        <td class="number">
                            {{ number_format($detail->qty_efektif, 0, ',', '.') }}
                            @if ($detail->qty_retur > 0)
                                <br><span style="font-size: 9px; color: #991b1b;">({{ number_format($detail->qty_retur, 0, ',', '.') }} pcs retur)</span>
                            @endif
                        </td>
                        <td class="number">Rp {{ number_format($detail->harga_satuan, 0, ',', '.') }}</td>
                        <td class="number">Rp {{ number_format($detail->subtotal_efektif, 0, ',', '.') }}</td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="6" class="number">Subtotal Invoice {{ $invoice->nomor_tagihan }}</td>
                    <td class="number">Rp {{ number_format($subtotalInvoice, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @empty
        <p>Belum ada invoice yang tergabung di batch ini.</p>
    @endforelse

    <table class="grand-total">
        <tr>
            <td>TOTAL TAGIHAN BATCH</td>
            <td class="number">Rp {{ number_format($totalTagihan, 0, ',', '.') }}</td>
        </tr>
    </table>

    @if ($batch->catatan)
        <table class="info">
            <tr>
                <td class="label">Catatan</td>
                <td>: {{ $batch->catatan }}</td>
            </tr>
        </table>
    @endif

    <table class="signature-ctn">
        <tr>
            <td></td>
            <td>
                <div class="signature-block">
                    <p class="signature-date">{{ now()->locale('id')->translatedFormat('d F Y') }}</p>
                    <p class="signature-name">Suratno</p>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
