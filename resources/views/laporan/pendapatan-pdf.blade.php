@extends('laporan.print')
@section('title', 'Laporan Pendapatan')
@section('report')
    <table class="summary">
        <tr>
            <th>Pemasukan</th>
            <th>Modal (barang keluar)</th>
            <th>Laba</th>
        </tr>
        <tr>
            @php $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp
            <td class="num">{{ $rp($summary['revenue']) }}</td>
            <td class="num">{{ $rp($summary['capital']) }}</td>
            <td class="num">{{ $rp($summary['profit']) }}</td>
        </tr>
    </table>

    <h2>Rincian Pemasukan ({{ $incomes->count() }})</h2>
    <table>
        <thead>
            <tr>
                <th>Tanggal</th><th>User</th><th>Cabang</th><th>Jumlah</th><th>Metode</th><th>Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($incomes as $income)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($income->income_date)->format('d/m/Y') }}</td>
                    <td>{{ $income->user?->name ?? '-' }}</td>
                    <td>{{ $income->branch?->name ?? '-' }}</td>
                    <td class="num">{{ $rp($income->amount) }}</td>
                    <td>{{ $income->payment_method }}</td>
                    <td>{{ $income->notes ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Tidak ada data pada filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Rincian Pengeluaran / Modal ({{ count($expenses) }})</h2>
    <table>
        <thead>
            <tr>
                <th>Tanggal</th><th>No. Distribusi</th><th>Penerima</th><th>Barang</th><th>Jumlah</th><th>Harga</th><th>Subtotal</th>
            </tr>
        </thead>
        <tbody>
            @forelse($expenses as $expense)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($expense['date'])->format('d/m/Y') }}</td>
                    <td>{{ $expense['distribution_number'] }}</td>
                    <td>{{ $expense['recipient_name'] ?? '-' }}</td>
                    <td>{{ $expense['product_name'] ?? '-' }}</td>
                    <td class="num">{{ rtrim(rtrim(number_format((float) $expense['quantity'], 3, ',', '.'), '0'), ',') }}</td>
                    <td class="num">{{ $rp($expense['unit_price']) }}</td>
                    <td class="num">{{ $rp($expense['subtotal']) }}</td>
                </tr>
            @empty
                <tr><td colspan="7">Tidak ada data pada filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
