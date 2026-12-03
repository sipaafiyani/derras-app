<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Rekap Pembayaran - {{ $subkontraktor->nama_konveksi }}</title>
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
        }

        table.info td.label {
            width: 140px;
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
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo">
                <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras">
            </td>
            <td class="invoice-title">
                <h1>REKAP PEMBAYARAN VENDOR</h1>
                <p class="subtitle">Derras Konveksi &mdash; Rekap Produksi Eksternal</p>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    <table class="info">
        <tr>
            <td class="label">Nama Konveksi</td>
            <td>: {{ $subkontraktor->nama_konveksi }}</td>
        </tr>
        <tr>
            <td class="label">Periode</td>
            <td>: {{ \Illuminate\Support\Carbon::parse($tanggalMulai)->translatedFormat('d M Y') }}
                &ndash; {{ \Illuminate\Support\Carbon::parse($tanggalSelesai)->translatedFormat('d M Y') }}</td>
        </tr>
    </table>

    <table class="rincian">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Artikel</th>
                <th class="number">Jumlah (pcs)</th>
                <th class="number">Harga Beli/pcs</th>
                <th class="number">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rincian as $item)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($item->tanggal)->translatedFormat('d M Y') }}</td>
                    <td>{{ $item->artikelVariant?->nama_lengkap ?? '-' }}</td>
                    <td class="number">{{ number_format($item->jumlah_pcs, 0, ',', '.') }}</td>
                    <td class="number">Rp {{ number_format($item->harga_beli_per_pcs_saat_itu, 0, ',', '.') }}</td>
                    <td class="number">Rp {{ number_format($item->subtotal, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">Tidak ada data produksi eksternal pada periode ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" class="number">Total Bayar</td>
                <td class="number">Rp {{ number_format($total, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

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
