<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Kwitansi - {{ $pembayaran->nomor_kwitansi }}</title>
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

        // Pembayaran menyasar SATU dari dua target yang saling eksklusif (lihat
        // App\Models\Pembayaran::booted()): invoice tunggal (alur LAMA) atau batch
        // TagihanBrandRecord gabungan beberapa invoice (alur BARU) -- digeneralisasi di sini
        // supaya kwitansi bisa dicetak utk keduanya tanpa blade terpisah.
        $invoiceBrand = $pembayaran->invoiceBrand;
        $tagihanBrand = $pembayaran->tagihanBrand;
        $isBatch = $invoiceBrand === null;

        $namaBrand = $isBatch ? $tagihanBrand->brand->nama_brand : $invoiceBrand->brand->nama_brand;
        $nomorTagihanLabel = $isBatch
            ? 'Batch #' . $tagihanBrand->id . ' (' . $tagihanBrand->invoices()->count() . ' invoice tergabung)'
            : $invoiceBrand->nomor_tagihan;

        // sisa_tagihan/sisa_belum_dibayar & status_pembayaran/status_otomatis masing-masing
        // bukan properti yang di-cache Eloquent (accessor biasa, query agregat jalan ulang
        // tiap diakses) -- ditampung ke variabel lokal SEKALI di sini.
        $sisaTagihan = $isBatch ? $tagihanBrand->sisa_belum_dibayar : $invoiceBrand->sisa_tagihan;
        $sudahLunas = $isBatch
            ? $tagihanBrand->status_otomatis === 'lunas'
            : $invoiceBrand->status_pembayaran === 'lunas';
    @endphp

    <table class="header-ctn">
        <tr>
            <td class="logo">
                <img src="data:image/png;base64,{{ $logoBase64 }}" alt="Logo Derras">
            </td>
            <td class="invoice-title">
                <h1>KWITANSI</h1>
                <p class="subtitle">Derras Konveksi &mdash; Bukti Pembayaran</p>
            </td>
            <td class="logo-spacer"></td>
        </tr>
    </table>
    <hr class="header-rule">

    <table class="info">
        <tr>
            <td class="label">Nomor Kwitansi</td>
            <td>: {{ $pembayaran->nomor_kwitansi }}</td>
        </tr>
        <tr>
            <td class="label">Tanggal Bayar</td>
            <td>: {{ \Illuminate\Support\Carbon::parse($pembayaran->tanggal_bayar)->locale('id')->translatedFormat('d F Y') }}</td>
        </tr>
        <tr>
            <td class="label">Brand</td>
            <td>: {{ $namaBrand }}</td>
        </tr>
        <tr>
            <td class="label">Nomor Tagihan</td>
            <td>: {{ $nomorTagihanLabel }}</td>
        </tr>
        <tr>
            <td class="label">Metode Bayar</td>
            <td>: {{ match ($pembayaran->metode_bayar) {
                'transfer' => 'Transfer',
                'cash' => 'Cash',
                default => 'Lainnya',
            } }}</td>
        </tr>
        <tr>
            <td class="label">Mode Pembayaran</td>
            <td>: {{ $pembayaran->mode === 'nominal' ? 'Nominal' : 'Per Item' }}</td>
        </tr>
    </table>

    @if ($pembayaran->mode === 'nominal')
        {{-- Mode Nominal: bayar sejumlah nominal langsung ke tagihan, TANPA rincian per
             item sama sekali (tidak ada baris PembayaranDetail utk pembayaran ini) --
             tabel rincian per-artikel diganti ringkasan nominal polos. --}}
        <table class="rincian">
            <thead>
                <tr>
                    <th>Keterangan</th>
                    <th class="number">Nominal</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>Pembayaran langsung untuk tagihan {{ $nomorTagihanLabel }} (tanpa rincian per item)</td>
                    <td class="number">Rp {{ number_format($pembayaran->nominal_langsung, 0, ',', '.') }}</td>
                </tr>
            </tbody>
            <tfoot>
                <tr>
                    <td class="number">Total Dibayar</td>
                    <td class="number">Rp {{ number_format($pembayaran->total_nominal, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @else
        <table class="rincian">
            <thead>
                <tr>
                    <th>Artikel</th>
                    <th class="number">Qty Dibayar (pcs)</th>
                    <th class="number">Harga / pcs</th>
                    <th class="number">Subtotal</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($pembayaran->details as $detail)
                    <tr>
                        @if ($detail->invoice_brand_detail_id)
                            {{-- Alur LAMA -- alokasi per ARTIKEL, tidak berubah. --}}
                            <td>{{ $detail->invoiceBrandDetail->artikelVariant->nama_lengkap }}</td>
                            <td class="number">{{ number_format($detail->qty_dibayar, 0, ',', '.') }}</td>
                            <td class="number">Rp {{ number_format($detail->invoiceBrandDetail->harga_satuan, 0, ',', '.') }}</td>
                            <td class="number">Rp {{ number_format($detail->nominal_dibayar, 0, ',', '.') }}</td>
                        @else
                            {{-- Alur BARU -- alokasi per INVOICE dalam batch (lihat
                                 App\Filament\Schemas\PembayaranDetailBatchRepeater), tidak
                                 ada konsep qty/harga per pcs di level ini. --}}
                            <td>Invoice {{ $detail->invoiceBrand->nomor_tagihan }} (alokasi langsung, tanpa rincian artikel)</td>
                            <td class="number">-</td>
                            <td class="number">-</td>
                            <td class="number">Rp {{ number_format($detail->nominal_dibayar, 0, ',', '.') }}</td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="4">Tidak ada rincian pembayaran.</td>
                    </tr>
                @endforelse
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="3" class="number">Total Dibayar</td>
                    <td class="number">Rp {{ number_format($pembayaran->total_nominal, 0, ',', '.') }}</td>
                </tr>
            </tfoot>
        </table>
    @endif

    @if ($sudahLunas)
        <div class="status-box lunas">LUNAS &mdash; Tagihan {{ $nomorTagihanLabel }} sudah dibayar penuh.</div>
    @else
        <div class="status-box belum-lunas">
            Sisa tagihan {{ $nomorTagihanLabel }}: Rp {{ number_format($sisaTagihan, 0, ',', '.') }}
        </div>
    @endif

    @if ($pembayaran->keterangan)
        <table class="info">
            <tr>
                <td class="label">Keterangan</td>
                <td>: {{ $pembayaran->keterangan }}</td>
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
