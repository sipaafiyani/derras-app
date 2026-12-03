<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice Vendor - {{ $invoiceVendor->nomor }}</title>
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
    {{-- Logo di-embed sebagai base64 -- pola sama dengan pdf/invoice-brand.blade.php. --}}
    @php
        $logoBase64 = base64_encode(file_get_contents(public_path('images/logo.png')));
        $totalNilai = $invoiceVendor->total_tagihan;
        $totalQty = $invoiceVendor->details->sum('qty');
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo">
                <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras">
            </td>
            <td class="invoice-title">
                <h1>INVOICE</h1>
                <p class="subtitle">Derras Konveksi &mdash; Tagihan Vendor</p>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    {{-- Nomor invoice REUSE nomor InvoiceVendor yang sama dengan Surat Jalan -- lihat
         catatan yang sama di pdf/surat-jalan-vendor.blade.php. --}}
    <table class="info">
        <tr>
            <td class="label">Nomor Invoice</td>
            <td>: {{ $invoiceVendor->nomor }}</td>
            <td class="label">Tanggal</td>
            <td>: {{ \Illuminate\Support\Carbon::parse($invoiceVendor->tanggal_tagihan)->locale('id')->translatedFormat('d F Y') }}</td>
        </tr>
        {{-- Baris "Status" (Lunas/Sebagian Dibayar/Belum Dibayar) SENGAJA TIDAK ditampilkan
             di sini -- invoice ini dokumen tagihan resmi yang dicetak sekali lalu bisa
             beredar/disimpan vendor, sementara status_pembayaran BISA berubah kapan saja
             setelah itu (mis. baru lunas belakangan). Mencetak status di PDF berisiko jadi
             informasi basi begitu ada pembayaran baru setelah PDF dicetak -- status
             sebenarnya cukup dilihat live di halaman View Invoice Vendor (Filament), bukan
             di dokumen cetak yang immutable. --}}
        <tr>
            <td class="label">Vendor</td>
            <td>: {{ $invoiceVendor->subkontraktor->nama_konveksi }}</td>
            <td class="label"></td>
            <td></td>
        </tr>
    </table>

    <table class="rincian">
        <thead>
            <tr>
                <th class="center" style="width: 32px;">No</th>
                <th>Artikel</th>
                <th>Warna</th>
                <th>Ukuran</th>
                <th class="number">Qty (pcs)</th>
                <th class="number">Harga / pcs</th>
                <th class="number">Subtotal</th>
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
                    <td class="number">Rp {{ number_format($detail->harga_satuan, 0, ',', '.') }}</td>
                    <td class="number">Rp {{ number_format($detail->subtotal, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7">Tidak ada rincian tagihan.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="number">Total</td>
                <td class="number">{{ number_format($totalQty, 0, ',', '.') }}</td>
                <td></td>
                <td class="number">Rp {{ number_format($totalNilai, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    @if ($invoiceVendor->keterangan)
        <table class="info">
            <tr>
                <td class="label">Keterangan</td>
                <td>: {{ $invoiceVendor->keterangan }}</td>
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
