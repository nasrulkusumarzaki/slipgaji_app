<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Slip Gaji {{ $slip['nomor'] }}</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 24mm 20mm;
        }

        body {
            color: #292524;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            line-height: 1.45;
        }

        h1 {
            color: #115e59;
            font-size: 22px;
            margin: 0 0 3px;
        }

        h2 {
            font-size: 12px;
            margin: 18px 0 8px;
        }

        .muted {
            color: #78716c;
        }

        .header {
            border-bottom: 2px solid #0f766e;
            margin-bottom: 18px;
            padding-bottom: 12px;
        }

        .summary,
        .details,
        .attendance {
            border-collapse: collapse;
            width: 100%;
        }

        .summary td {
            padding: 4px 0;
            width: 50%;
        }

        .details th,
        .details td,
        .attendance th,
        .attendance td {
            border-bottom: 1px solid #e7e5e4;
            padding: 8px 7px;
            text-align: left;
        }

        .details th,
        .attendance th {
            background: #f5f5f4;
            font-weight: bold;
        }

        .amount {
            text-align: right !important;
            white-space: nowrap;
        }

        .total td {
            border-top: 2px solid #0f766e;
            color: #115e59;
            font-size: 12px;
            font-weight: bold;
        }

        .footer {
            border-top: 1px solid #e7e5e4;
            color: #78716c;
            font-size: 9px;
            margin-top: 24px;
            padding-top: 8px;
            text-align: right;
        }
    </style>
</head>
<body>
    <header class="header">
        <h1>Slip Gaji</h1>
        <div class="muted">{{ $namaPengguna }}</div>
    </header>

    <table class="summary">
        <tr>
            <td><span class="muted">Pekerjaan</span><br><strong>{{ $slip['nama_pekerjaan'] }}</strong></td>
            <td><span class="muted">Nomor slip</span><br><strong>{{ $slip['nomor'] }}</strong></td>
        </tr>
        <tr>
            <td>
                <span class="muted">Periode kerja</span><br>
                {{ \Carbon\CarbonImmutable::parse($slip['periode_mulai'])->locale('id')->translatedFormat('d F Y') }}
                – {{ \Carbon\CarbonImmutable::parse($slip['periode_selesai'])->locale('id')->translatedFormat('d F Y') }}
            </td>
            <td>
                <span class="muted">Tanggal cair</span><br>
                {{ \Carbon\CarbonImmutable::parse($slip['tanggal_cair'])->locale('id')->translatedFormat('d F Y') }}
            </td>
        </tr>
        <tr>
            <td><span class="muted">Status</span><br><strong>{{ $slip['status'] === 'cair' ? 'Cair' : 'Ngegantung' }}</strong></td>
            <td></td>
        </tr>
    </table>

    <h2>Rincian gaji</h2>
    <table class="details">
        <thead>
            <tr>
                <th>Komponen</th>
                <th class="amount">Jumlah</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Gaji pokok</td>
                <td class="amount">Rp{{ number_format($slip['gaji_pokok'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>Lembur ({{ rtrim(rtrim(number_format($slip['jam_lembur'], 1, ',', '.'), '0'), ',') }} jam × Rp{{ number_format($slip['tarif_lembur'], 0, ',', '.') }})</td>
                <td class="amount">Rp{{ number_format($slip['lembur'], 0, ',', '.') }}</td>
            </tr>
            <tr>
                <td>
                    Bonus ({{ $slip['minggu_bonus'] }} minggu × Rp{{ number_format($slip['tarif_bonus'], 0, ',', '.') }})
                    @if ($slip['minggu_hangus'] > 0)
                        <br><span class="muted">{{ $slip['minggu_hangus'] }} minggu hangus</span>
                        @foreach ($slip['minggu_hangus_tanggal'] as $minggu)
                            <br><span class="muted">
                                {{ \Carbon\CarbonImmutable::parse($minggu['mulai'])->locale('id')->translatedFormat('d F') }}
                                – {{ \Carbon\CarbonImmutable::parse($minggu['selesai'])->locale('id')->translatedFormat('d F Y') }}
                            </span>
                        @endforeach
                    @endif
                </td>
                <td class="amount">Rp{{ number_format($slip['bonus'], 0, ',', '.') }}</td>
            </tr>
            <tr class="total">
                <td>Total</td>
                <td class="amount">Rp{{ number_format($slip['total'], 0, ',', '.') }}</td>
            </tr>
        </tbody>
    </table>

    <h2>Ringkasan kehadiran</h2>
    <table class="attendance">
        <thead>
            <tr>
                <th>Masuk</th>
                <th>Sakit</th>
                <th>Izin</th>
                <th>Libur</th>
                <th>Alpa</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>{{ $slip['kehadiran']['masuk'] }}</td>
                <td>{{ $slip['kehadiran']['sakit'] }}</td>
                <td>{{ $slip['kehadiran']['izin'] }}</td>
                <td>{{ $slip['kehadiran']['libur'] }}</td>
                <td>{{ $slip['kehadiran']['alpa'] }}</td>
            </tr>
        </tbody>
    </table>

    <footer class="footer">Dicetak pada {{ $tanggalCetak }}</footer>
</body>
</html>
