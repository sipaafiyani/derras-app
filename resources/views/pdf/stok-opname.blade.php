<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Berita Acara Stok Opname - {{ $opname->nomor }}</title>
    <style>
        body { font-family: 'Helvetica', 'Arial', sans-serif; font-size: 12px; color: #1f2937; }
        table.header-ctn { width: 100%; }
        table.header-ctn td { vertical-align: middle; }
        table.header-ctn td.logo, table.header-ctn td.logo-spacer { width: 70px; }
        table.header-ctn img { width: 48px; }
        table.header-ctn .doc-title { text-align: center; }
        table.header-ctn h1 { font-size: 20px; letter-spacing: 2px; margin: 0; }
        table.header-ctn .subtitle { margin: 4px 0 0 0; text-align: center; color: #6b7280; }
        .header-rule { border: none; border-top: 2px solid #1f2937; margin: 12px 0 16px 0; }
        table.info { width: 100%; margin-bottom: 12px; }
        table.info td { padding: 2px 0; vertical-align: top; }
        table.info td.label { width: 130px; color: #6b7280; }
        table.rincian { width: 100%; border-collapse: collapse; }
        table.rincian th, table.rincian td { border: 1px solid #d1d5db; padding: 5px 8px; text-align: left; }
        table.rincian th { background-color: #f3f4f6; }
        table.rincian td.number, table.rincian th.number { text-align: right; }
        tfoot td { font-weight: bold; }
        .signature-ctn { width: 100%; margin-top: 40px; }
        .signature-ctn td { width: 50%; text-align: center; vertical-align: top; }
        .signature-block { width: 220px; margin: 0 auto; text-align: center; }
        .signature-block .signature-role { margin: 0 0 60px 0; }
        .signature-block .signature-name { margin: 0; padding-top: 4px; border-top: 1px solid #1f2937; font-weight: bold; }
    </style>
</head>
<body>
    @php
        $logoBase64 = base64_encode(file_get_contents(public_path('images/logo.png')));
        $fmt = fn ($n) => $n === null ? '' : number_format((int) $n, 0, ',', '.');
        $fmtRp = fn (?float $n) => $n === null ? '' : 'Rp ' . number_format($n, 0, ',', '.');
        // Berita acara cetak SENGAJA cuma menampilkan baris yang SUDAH DIHITUNG
        // (stok_fisik terisi) -- baris yang masih kosong (belum/tidak dihitung, mis. varian
        // Screamous lain yang tidak ikut opname ini) tidak relevan ditampilkan di dokumen
        // hasil hitung fisik. Kolom Stok Sistem & Selisih SENGAJA dihapus dari cetakan atas
        // permintaan user -- dokumen ini murni catatan HASIL hitung fisik + nilainya, bukan
        // rekonsiliasi sistem (rekonsiliasi tetap ada di layar Detail Hitung Fisik).
        $details = $opname->details
            ->whereNotNull('stok_fisik')
            ->sortBy(fn ($d) => $d->artikelVariant->nama_lengkap)
            ->values();
        $totalStokFisik = $details->sum('stok_fisik');
        $totalNilaiFisik = $details->sum('nilai_fisik');
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo"><img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras"></td>
            <td class="doc-title">
                <h1>BERITA ACARA STOK OPNAME</h1>
                <p class="subtitle">{{ $opname->nomor }}</p>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    <table class="info">
        <tr>
            <td class="label">Tanggal Opname</td>
            <td>{{ $opname->tanggal->translatedFormat('d M Y') }}</td>
        </tr>
        <tr>
            <td class="label">Brand</td>
            <td>{{ $opname->brand->nama_brand ?? 'Semua brand' }}</td>
        </tr>
        <tr>
            <td class="label">Status</td>
            <td>{{ ucfirst($opname->status) }}{{ $opname->selesai_at ? ' (' . $opname->selesai_at->translatedFormat('d M Y H:i') . ')' : '' }}</td>
        </tr>
        @if (filled($opname->catatan))
            <tr>
                <td class="label">Catatan</td>
                <td>{{ $opname->catatan }}</td>
            </tr>
        @endif
    </table>

    <table class="rincian">
        <thead>
            <tr>
                <th style="width:24px;">#</th>
                <th>Artikel</th>
                <th class="number">Stok Fisik</th>
                <th class="number">Harga/pcs</th>
                <th class="number">Nilai (Stok Fisik)</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($details as $i => $d)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $d->artikelVariant->nama_lengkap }}</td>
                    <td class="number">{{ $fmt($d->stok_fisik) }}</td>
                    <td class="number">{{ $fmtRp($d->harga_satuan) }}</td>
                    <td class="number">{{ $fmtRp($d->nilai_fisik) }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td colspan="2">Total</td>
                <td class="number">{{ $fmt($totalStokFisik) }}</td>
                <td></td>
                <td class="number">{{ $fmtRp($totalNilaiFisik) }}</td>
            </tr>
        </tfoot>
    </table>

    <table class="signature-ctn">
        <tr>
            <td>
                <div class="signature-block">
                    <p class="signature-role">Petugas Hitung</p>
                    <p class="signature-name">(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</p>
                </div>
            </td>
            <td>
                <div class="signature-block">
                    <p class="signature-role">Mengetahui</p>
                    <p class="signature-name">(&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;)</p>
                </div>
            </td>
        </tr>
    </table>
</body>
</html>
