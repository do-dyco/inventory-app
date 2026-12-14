@extends('laporan.print')
@section('title', 'Laporan Pengembalian')
@section('report')
    <table>
        <thead>
            <tr>
                <th>Nomor</th><th>Tanggal</th><th>Distribusi</th><th>User</th><th>Barang</th><th>Jumlah</th>
            </tr>
        </thead>
        <tbody>
            @forelse($returns as $return)
                <tr>
                    <td>{{ $return['return_number'] }}</td>
                    <td>{{ \Illuminate\Support\Carbon::parse($return['return_date'])->format('d/m/Y') }}</td>
                    <td>{{ $return['distribution_number'] ?? '-' }}</td>
                    <td>{{ $return['user_name'] ?? '-' }}</td>
                    <td>{{ $return['product_name'] ?? '-' }}</td>
                    <td class="num">{{ number_format((float) $return['quantity'], 3, ',', '.') }}</td>
                </tr>
            @empty
                <tr><td colspan="6">Tidak ada data pada filter ini.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
