<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kartu Stok - {{ $kartu['variant']->nama_lengkap }}</title>
    <style>
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 12px; color: #1f2937; }
        table.header-ctn { width: 100%; }
        table.header-ctn td { vertical-align: middle; }
        table.header-ctn td.logo, table.header-ctn td.logo-spacer { width: 70px; }
        table.header-ctn img { width: 48px; }
        table.header-ctn .doc-title { text-align: center; }
        table.header-ctn h1 { font-size: 22px; letter-spacing: 3px; margin: 0; }
        .header-rule { border: none; border-top: 2px solid #1f2937; margin: 12px 0 16px 0; }
        table.info { width: 100%; margin-bottom: 12px; }
        table.info td { padding: 2px 0; vertical-align: top; }
        table.info td.label { width: 130px; color: #6b7280; }
        table.rincian { width: 100%; border-collapse: collapse; }
        table.rincian th, table.rincian td { border: 1px solid #d1d5db; padding: 5px 8px; text-align: left; }
        table.rincian th { background-color: #f3f4f6; }
        table.rincian td.number, table.rincian th.number { text-align: right; }
        tfoot td { font-weight: bold; }
        tr.awal td { color: #6b7280; font-style: italic; }
    </style>
</head>
<body>
    @php
        $logoBase64 = base64_encode(file_get_contents(public_path('images/logo.png')));
        $fmt = fn ($n) => number_format((int) $n, 0, ',', '.');
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo"><img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras"></td>
            <td class="doc-title"><h1>KARTU STOK</h1></td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    <table class="info">
        <tr>
            <td class="label">Artikel / Varian</td>
            <td>{{ $kartu['variant']->nama_lengkap }}</td>
        </tr>
        <tr>
            <td class="label">Brand</td>
            <td>{{ $kartu['variant']->artikel->brand->nama_brand ?? '-' }}</td>
        </tr>
        <tr>
            <td class="label">Periode</td>
            <td>
                {{ $kartu['dari'] ? $kartu['dari']->translatedFormat('d M Y') : 'awal' }}
                &ndash;
                {{ $kartu['sampai'] ? $kartu['sampai']->translatedFormat('d M Y') : 'sekarang' }}
            </td>
        </tr>
        <tr>
            <td class="label">Dicetak</td>
            <td>{{ now()->translatedFormat('d M Y H:i') }}</td>
        </tr>
    </table>

    <table class="rincian">
        <thead>
            <tr>
                <th>Tanggal</th>
                <th>Keterangan</th>
                <th class="number">Masuk</th>
                <th class="number">Keluar</th>
                <th class="number">Saldo</th>
            </tr>
        </thead>
        <tbody>
            <tr class="awal">
                <td>&mdash;</td>
                <td>Saldo awal</td>
                <td class="number">&mdash;</td>
                <td class="number">&mdash;</td>
                <td class="number">{{ $fmt($kartu['saldo_awal']) }}</td>
            </tr>
            @forelse ($kartu['baris'] as $baris)
                <tr>
                    <td>{{ $baris['tanggal']->translatedFormat('d M Y') }}</td>
                    <td>{{ $baris['keterangan'] }}</td>
                    <td class="number">{{ $baris['masuk'] ? $fmt($baris['masuk']) : '' }}</td>
                    <td class="number">{{ $baris['keluar'] ? $fmt($baris['keluar']) : '' }}</td>
                    <td class="number">{{ $fmt($baris['saldo']) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="text-align:center; color:#6b7280;">Tidak ada mutasi pada rentang ini.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Total</td>
                <td class="number">{{ $fmt($kartu['total_masuk']) }}</td>
                <td class="number">{{ $fmt($kartu['total_keluar']) }}</td>
                <td class="number">{{ $fmt($kartu['saldo_akhir']) }}</td>
            </tr>
        </tfoot>
    </table>
</body>
</html>
