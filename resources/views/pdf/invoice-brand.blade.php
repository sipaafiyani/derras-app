<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Invoice - {{ $invoice->nomor_tagihan }}</title>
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

        .status-box.dibatalkan {
            background-color: #fee2e2;
            color: #991b1b;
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
        $totalNilai = $invoice->total_nilai_tagihan;
        $totalQty = $invoice->detail->sum('qty');
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo">
                <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras">
            </td>
            <td class="invoice-title">
                <h1>INVOICE</h1>
                <p class="subtitle">Derras Konveksi &mdash; Tagihan Brand</p>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    @if ($invoice->sudah_dibatalkan)
        <div class="status-box dibatalkan">
            INVOICE DIBATALKAN @ {{ \Illuminate\Support\Carbon::parse($invoice->dibatalkan_at)->locale('id')->translatedFormat('d F Y') }}
            @if ($invoice->alasan_pembatalan) &mdash; {{ $invoice->alasan_pembatalan }} @endif
        </div>
    @endif

    <table class="info">
        <tr>
            <td class="label">Nomor Invoice</td>
            <td>: {{ $invoice->nomor_tagihan }}</td>
            <td class="label">Tanggal</td>
            <td>: {{ \Illuminate\Support\Carbon::parse($invoice->tanggal_tagihan)->locale('id')->translatedFormat('d F Y') }}</td>
        </tr>
        <tr>
            <td class="label">Brand</td>
            <td>: {{ $invoice->brand->nama_brand }}</td>
            <td class="label">No. Surat Jalan</td>
            <td>: {{ $invoice->pengiriman?->no_surat_jalan ?? '-' }}</td>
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
            @forelse ($invoice->detail as $i => $detail)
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

    @if ($invoice->keterangan)
        <table class="info">
            <tr>
                <td class="label">Keterangan</td>
                <td>: {{ $invoice->keterangan }}</td>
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
