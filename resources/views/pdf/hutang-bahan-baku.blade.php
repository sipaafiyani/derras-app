<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kartu Hutang Bahan Baku</title>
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
            margin-bottom: 12px;
        }

        table.info td {
            padding: 2px 0;
            vertical-align: top;
        }

        table.info td.label {
            width: 140px;
            color: #6b7280;
        }

        .sisa-hutang-box {
            width: 100%;
            margin: 12px 0 16px 0;
            padding: 10px 14px;
            border-radius: 4px;
            background-color: #fef2f2;
            border: 1px solid #fecaca;
        }

        .sisa-hutang-box .label {
            font-size: 11px;
            color: #991b1b;
            margin: 0 0 2px 0;
        }

        .sisa-hutang-box .nilai {
            font-size: 20px;
            font-weight: bold;
            color: #991b1b;
            margin: 0;
        }

        table.rincian {
            width: 100%;
            border-collapse: collapse;
        }

        table.rincian th,
        table.rincian td {
            border: 1px solid #d1d5db;
            padding: 5px 7px;
            text-align: left;
        }

        table.rincian th {
            background-color: #f3f4f6;
            font-size: 11px;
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
    {{-- Logo di-embed sebagai base64 -- pola sama dengan seluruh template pdf/ lain. --}}
    @php
        $logoBase64 = base64_encode(file_get_contents(public_path('images/logo.png')));
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo">
                <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras">
            </td>
            <td class="invoice-title">
                <h1>KARTU HUTANG BAHAN BAKU</h1>
                <p class="subtitle">Derras Konveksi</p>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    <table class="info">
        <tr>
            <td class="label">Rentang Tanggal</td>
            <td>
                @if ($tanggalMulai || $tanggalSelesai)
                    : {{ $tanggalMulai ? \Illuminate\Support\Carbon::parse($tanggalMulai)->translatedFormat('d M Y') : 'Awal' }}
                    &ndash; {{ $tanggalSelesai ? \Illuminate\Support\Carbon::parse($tanggalSelesai)->translatedFormat('d M Y') : 'Sekarang' }}
                @else
                    : Semua data
                @endif
            </td>
        </tr>
        {{-- Saldo Awal Periode CUMA ditampilkan kalau tanggal_mulai difilter (ada histori
             SEBELUM periode yang tidak ikut dicetak) -- supaya baris footer bisa
             direkonsiliasi: Saldo Awal + Barang Masuk - Pembayaran = Saldo Akhir (baris
             terakhir), lihat catatan lengkap di HutangBahanBakuPdfController. --}}
        @if ($tanggalMulai)
            <tr>
                <td class="label">Saldo Awal Periode</td>
                <td>: Rp {{ number_format($saldoAwalPeriode, 0, ',', '.') }}</td>
            </tr>
        @endif
    </table>

    <div class="sisa-hutang-box">
        <p class="label">SISA HUTANG SAAT INI</p>
        <p class="nilai">Rp {{ number_format($sisaHutangSaatIni, 0, ',', '.') }}</p>
    </div>

    {{-- Struktur kolom PERSIS meniru Excel lama: Barang Masuk & Potongan/Pembayaran di
         kolom TERPISAH (bukan digabung jadi satu kolom nominal+jenis) -- lihat requirement
         eksplisit poin 2. --}}
    <table class="rincian">
        <thead>
            <tr>
                <th class="center" style="width: 26px;">No</th>
                <th>Tanggal</th>
                <th>Keterangan</th>
                <th class="number">Barang Masuk</th>
                <th class="number">Potongan / Pembayaran</th>
                <th class="number">Sisa Hutang</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rincian as $i => $item)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($item->tanggal)->translatedFormat('d M Y') }}</td>
                    <td>{{ $item->keterangan ?: '-' }}</td>
                    <td class="number">{{ $item->jenis === 'barang_masuk' ? number_format($item->nominal, 0, ',', '.') : '' }}</td>
                    <td class="number">{{ $item->jenis === 'pembayaran' ? number_format($item->nominal, 0, ',', '.') : '' }}</td>
                    <td class="number">{{ number_format($item->saldo_berjalan, 0, ',', '.') }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">Tidak ada transaksi pada rentang tanggal ini.</td>
                </tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="number">Total</td>
                <td class="number">{{ number_format($totalBarangMasuk, 0, ',', '.') }}</td>
                <td class="number">{{ number_format($totalPembayaran, 0, ',', '.') }}</td>
                <td class="number">{{ number_format($saldoAkhirPeriode, 0, ',', '.') }}</td>
            </tr>
        </tfoot>
    </table>

    <table class="signature-ctn">
        <tr>
            <td></td>
            <td>
                <div class="signature-block">
                    <p class="signature-date">
                        Dicetak oleh: {{ auth()->user()?->name ?? '-' }}<br>
                        {{ now()->locale('id')->translatedFormat('d F Y, H:i') }} WIB
                    </p>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
