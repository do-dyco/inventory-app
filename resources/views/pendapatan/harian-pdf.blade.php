@extends('laporan.print')

@section('title', 'Pendapatan Harian — ' . \Illuminate\Support\Carbon::parse($dates['start_date'])->format('d/m/Y'))

@section('report')
    @php $rp = fn ($v) => 'Rp ' . number_format((float) $v, 0, ',', '.'); @endphp
    <table class="summary">
        <tr>
            <th>Pemasukan</th>
            <th>Pengeluaran</th>
            <th>Sisa</th>
        </tr>
        <tr>
            <td class="num">{{ $rp($incomes->sum('amount')) }}</td>
            <td class="num">{{ $rp($expenses->sum('amount')) }}</td>
            <td class="num">{{ $rp($incomes->sum('amount') - $expenses->sum('amount')) }}</td>
        </tr>
    </table>

    <h2>Pemasukan ({{ $incomes->count() }})</h2>
    <table>
        <thead>
            <tr>
                <th>Menu</th>
                @if($showUser)<th>User</th>@endif
                <th>Qty</th>
                <th>Jumlah</th>
                <th>Metode</th>
                <th>Catatan</th>
            </tr>
        </thead>
        <tbody>
            @forelse($incomes as $income)
                <tr>
                    <td>{{ $income->menuItem?->name ?? '-' }}</td>
                    @if($showUser)<td>{{ $income->user?->name ?? '-' }}</td>@endif
                    <td class="num">{{ $income->quantity }}</td>
                    <td class="num">{{ $rp($income->amount) }}</td>
                    <td>{{ $income->payment_method }}</td>
                    <td>{{ $income->notes ?? '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="{{ $showUser ? 6 : 5 }}">Belum ada pemasukan hari ini.</td></tr>
            @endforelse
        </tbody>
    </table>

    <h2>Pengeluaran ({{ $expenses->count() }})</h2>
    <table>
        <thead>
            <tr>
                <th>Kode</th>
                <th>Deskripsi</th>
                <th>Jumlah</th>
                <th>Metode</th>
            </tr>
        </thead>
        <tbody>
            @forelse($expenses as $expense)
                <tr>
                    <td>{{ $expense->code }}</td>
                    <td>{{ $expense->description ?? '-' }}</td>
                    <td class="num">{{ $rp($expense->amount) }}</td>
                    <td>{{ $expense->payment_method }}</td>
                </tr>
            @empty
                <tr><td colspan="4">Belum ada pengeluaran hari ini.</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
