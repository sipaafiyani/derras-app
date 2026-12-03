<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Surat Jalan Vendor - {{ $invoiceVendor->nomor }}</title>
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

        table.rincian {
            width: 100%;
            border-collapse: collapse;
        }

        table.rincian th,
        table.rincian td {
            border: 1px solid #d1d5db;
            padding: 6px 8px;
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

        tfoot td {
            font-weight: bold;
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
            font-size: 26px;
            letter-spacing: 3px;
            margin: 0;
        }

        .header-rule {
            border: none;
            border-top: 2px solid #1f2937;
            margin: 12px 0 16px 0;
        }

        .catatan {
            margin: 16px 0;
            padding: 8px 12px;
            background-color: #f9fafb;
            border: 1px solid #e5e7eb;
            border-radius: 4px;
        }

        .signature-ctn {
            width: 100%;
            margin-top: 40px;
        }

        .signature-ctn td {
            width: 50%;
            text-align: center;
            vertical-align: top;
        }

        .signature-block {
            width: 220px;
            margin: 0 auto;
            text-align: center;
        }

        .signature-block .signature-role {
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
    {{-- Logo di-embed sebagai base64 -- pola sama dengan pdf/surat-jalan.blade.php (brand). --}}
    @php
        $logoBase64 = base64_encode(file_get_contents(public_path('images/logo.png')));
        $totalQty = $invoiceVendor->details->sum('qty');
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo">
                <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras">
            </td>
            <td class="invoice-title">
                <h1>SURAT JALAN</h1>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    {{-- Nomor surat jalan REUSE nomor InvoiceVendor (bukan nomor terpisah) -- lihat
         penjelasan keputusan ini di laporan yang menyertai fitur ini. Surat Jalan & Invoice
         Vendor SELALU dibuat bersamaan dari bulk action yang sama, jadi tidak pernah ada
         "surat jalan tanpa invoice" atau sebaliknya yang butuh nomor independen. --}}
    <table class="info">
        <tr>
            <td class="label">No. Surat Jalan</td>
            <td>: {{ $invoiceVendor->nomor }}</td>
            <td class="label">Tanggal</td>
            <td>: {{ \Illuminate\Support\Carbon::parse($invoiceVendor->tanggal_tagihan)->locale('id')->translatedFormat('d F Y') }}</td>
        </tr>
        <tr>
            <td class="label">Vendor</td>
            <td>: {{ $invoiceVendor->subkontraktor->nama_konveksi }}</td>
            <td class="label">Total Item</td>
            <td>: {{ $invoiceVendor->details->count() }} artikel</td>
        </tr>
    </table>

    {{-- TANPA kolom harga -- surat jalan ini bukti terima barang dari vendor, bukan tagihan
         (harga ada di dokumen Invoice Vendor terpisah). --}}
    <table class="rincian">
        <thead>
            <tr>
                <th class="center" style="width: 32px;">No</th>
                <th>Artikel</th>
                <th>Warna</th>
                <th>Ukuran</th>
                <th class="number">Jumlah (pcs)</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($invoiceVendor->details as $i => $detail)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>{{ $detail->artikelVariant->artikel->nama_artikel }}</td>
                    <td>{{ $detail->artikelVariant->warna?->nama_warna ?? '-' }}</td>
                    <td>{{ $detail->artikelVariant->ukuran->nama_ukuran }}</td>
                    <td class="number">{{ number_format($detail->qty, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">Tidak ada detail artikel.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="number">Total</td>
                <td class="number">{{ number_format($totalQty, 0, ',', '.') }} pcs</td>
            </tr>
        </tfoot>
    </table>

    @if ($invoiceVendor->keterangan)
        <div class="catatan">
            <strong>Keterangan:</strong> {{ $invoiceVendor->keterangan }}
        </div>
    @endif

    <table class="signature-ctn">
        <tr>
            <td>
                <div class="signature-block">
                    <p class="signature-role">Diserahkan oleh (Vendor),</p>
                    <p class="signature-name">( &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; )</p>
                </div>
            </td>
            <td>
                <div class="signature-block">
                    <p class="signature-role">Diterima oleh,</p>
                    <p class="signature-name">Suratno</p>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
