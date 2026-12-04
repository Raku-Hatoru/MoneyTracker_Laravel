@extends('admin.layouts.bauhaus')

@section('title', 'Dashboard Admin')
@section('page_title', 'Dashboard Statistik Global')

@section('content')
    <!-- Global System Metrics Grid -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus flex items-stretch">
            <div class="w-3 bg-bauhaus-blue border-r-[3px] border-bauhaus-ink shrink-0"></div>
            <div class="p-5 flex-1">
                <div class="font-display font-bold text-[10px] uppercase tracking-widest text-bauhaus-muted">USER AKTIF / TOTAL</div>
                <div class="font-display font-bold text-4xl tabular-nums mt-2">{{ $activeUsers }} <span class="text-lg text-bauhaus-muted">/ {{ $totalUsers }}</span></div>
                <div class="font-display font-bold text-[10px] uppercase mt-2 text-bauhaus-red">NONAKTIF: {{ $inactiveUsers }}</div>
            </div>
        </div>

        <div class="bg-bauhaus-yellow border-[3px] border-bauhaus-ink shadow-bauhaus p-5 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <span class="font-display font-bold text-[10px] uppercase tracking-widest">TRANSAKSI BULAN INI</span>
                <span class="w-3 h-3 rounded-full bg-bauhaus-ink inline-block"></span>
            </div>
            <div class="font-display font-bold text-4xl tabular-nums mt-2">{{ $monthlyTxCount }}</div>
            <div class="font-display font-bold text-[10px] uppercase mt-2">TOTAL SEMUA: {{ $totalTransactions }}</div>
        </div>

        <div class="bg-bauhaus-red text-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-5 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <span class="font-display font-bold text-[10px] uppercase tracking-widest">VOLUME BULAN INI</span>
                <span class="w-3 h-3 bg-bauhaus-white inline-block"></span>
            </div>
            <div class="font-display font-bold text-2xl tabular-nums mt-2">Rp {{ number_format($monthlyVolume, 0, ',', '.') }}</div>
            <div class="font-display font-bold text-[10px] uppercase mt-2">NON-TRANSFER GLOBAL</div>
        </div>

        <div class="bg-bauhaus-blue text-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-5 flex flex-col justify-between">
            <div class="flex items-center justify-between">
                <span class="font-display font-bold text-[10px] uppercase tracking-widest">RATA-RATA / USER</span>
                <span class="w-0 h-0 border-l-[6px] border-l-transparent border-r-[6px] border-r-transparent border-b-[10px] border-b-bauhaus-yellow"></span>
            </div>
            <div class="font-display font-bold text-4xl tabular-nums mt-2">{{ $avgTxPerUser }}</div>
            <div class="font-display font-bold text-[10px] uppercase mt-2">TX PER USER AKTIF (BLN INI)</div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="flex flex-wrap items-center gap-4">
        <a href="{{ route('admin.users.create') }}"
           class="bg-bauhaus-yellow text-bauhaus-ink border-[3px] border-bauhaus-ink px-5 py-3 font-display font-bold text-xs uppercase tracking-wider shadow-bauhaus hover:bg-bauhaus-yellow-soft active:translate-x-[2px] active:translate-y-[2px]">
            + Buat Akun User Baru
        </a>
        <a href="{{ route('admin.users.index') }}"
           class="bg-bauhaus-white text-bauhaus-ink border-[3px] border-bauhaus-ink px-5 py-3 font-display font-bold text-xs uppercase tracking-wider shadow-bauhaus hover:bg-bauhaus-container active:translate-x-[2px] active:translate-y-[2px]">
            Kelola Semua User →
        </a>
    </div>

    <!-- Per-User Usage Summary Table (Privacy-safe metrics) -->
    <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus">
        <div class="px-5 py-4 border-b-[3px] border-bauhaus-ink bg-bauhaus-container flex items-center justify-between">
            <h2 class="font-display font-bold text-sm uppercase tracking-wider">RINGKASAN AKTIVITAS PENGGUNA</h2>
            <span class="font-display font-bold text-[10px] uppercase bg-bauhaus-yellow border-[2px] border-bauhaus-ink px-2 py-0.5">
                PRIVASI TERJAGA (AGREGAT)
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b-[2px] border-bauhaus-ink bg-bauhaus-surface">
                        <th class="p-4 font-display font-bold text-xs uppercase">Pengguna</th>
                        <th class="p-4 font-display font-bold text-xs uppercase">Status</th>
                        <th class="p-4 font-display font-bold text-xs uppercase">Tx Bulan Ini</th>
                        <th class="p-4 font-display font-bold text-xs uppercase">Total Tx</th>
                        <th class="p-4 font-display font-bold text-xs uppercase">Total Saldo Dompet</th>
                        <th class="p-4 font-display font-bold text-xs uppercase text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($userSummaries as $user)
                        @php
                            $totalWalletBalance = $user->wallets->sum('current_balance');
                        @endphp
                        <tr class="border-b-[2px] border-bauhaus-ink last:border-b-0">
                            <td class="p-4">
                                <div class="font-bold">{{ $user->name }}</div>
                                <div class="text-xs text-bauhaus-muted">{{ $user->email }}</div>
                            </td>
                            <td class="p-4">
                                @if ($user->is_active)
                                    <span class="inline-block bg-bauhaus-yellow text-bauhaus-ink border-[2px] border-bauhaus-ink px-2.5 py-0.5 font-display font-bold text-[10px] uppercase">AKTIF</span>
                                @else
                                    <span class="inline-block bg-bauhaus-red text-bauhaus-white border-[2px] border-bauhaus-ink px-2.5 py-0.5 font-display font-bold text-[10px] uppercase">NONAKTIF</span>
                                @endif
                            </td>
                            <td class="p-4 font-display font-bold tabular-nums text-sm">
                                {{ $user->monthly_transactions_count }}
                            </td>
                            <td class="p-4 font-display font-bold tabular-nums text-sm">
                                {{ $user->total_transactions_count }}
                            </td>
                            <td class="p-4 font-display font-bold tabular-nums text-sm">
                                Rp {{ number_format($totalWalletBalance, 0, ',', '.') }}
                            </td>
                            <td class="p-4 text-right">
                                <a href="{{ route('admin.users.edit', $user) }}"
                                   class="inline-block bg-bauhaus-white border-[2px] border-bauhaus-ink px-3 py-1 font-display font-bold text-xs uppercase hover:bg-bauhaus-yellow">
                                    Kelola
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="p-6 text-center text-sm text-bauhaus-muted">Belum ada akun pengguna terdaftar.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
