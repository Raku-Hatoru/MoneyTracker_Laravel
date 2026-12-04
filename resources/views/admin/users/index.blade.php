@extends('admin.layouts.bauhaus')

@section('title', 'Manajemen User')
@section('page_title', 'Manajemen User')

@section('content')
    <!-- Filter & Search Bar -->
    <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <form method="GET" action="{{ route('admin.users.index') }}" class="flex flex-wrap items-center gap-3 flex-1">
            <input type="text" name="q" value="{{ $search }}" placeholder="Cari nama atau email..."
                   class="flex-1 min-w-[200px] bg-bauhaus-white border-[2px] border-bauhaus-ink px-3.5 py-2 text-sm focus:outline-none focus:border-[3px] focus:bg-bauhaus-yellow-soft/40">

            <select name="status" class="bg-bauhaus-white border-[2px] border-bauhaus-ink px-3.5 py-2 font-display font-bold text-xs uppercase focus:outline-none">
                <option value="all" @selected($status === 'all')>Semua Status</option>
                <option value="active" @selected($status === 'active')>Aktif</option>
                <option value="inactive" @selected($status === 'inactive')>Nonaktif</option>
            </select>

            <button type="submit"
                    class="bg-bauhaus-blue text-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2 font-display font-bold text-xs uppercase cursor-pointer hover:opacity-90">
                Filter
            </button>
        </form>

        <a href="{{ route('admin.users.create') }}"
           class="bg-bauhaus-yellow text-bauhaus-ink border-[3px] border-bauhaus-ink px-4 py-2.5 font-display font-bold text-xs uppercase shadow-bauhaus-sm hover:bg-bauhaus-yellow-soft shrink-0 text-center">
            + Tambah User
        </a>
    </div>

    <!-- Users Table -->
    <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b-[3px] border-bauhaus-ink bg-bauhaus-container">
                        <th class="p-4 font-display font-bold text-xs uppercase">Pengguna</th>
                        <th class="p-4 font-display font-bold text-xs uppercase">Status</th>
                        <th class="p-4 font-display font-bold text-xs uppercase">Bank</th>
                        <th class="p-4 font-display font-bold text-xs uppercase">Tunai</th>
                        <th class="p-4 font-display font-bold text-xs uppercase text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($users as $user)
                        @php
                            $bank = $user->wallets->firstWhere('type', 'bank');
                            $cash = $user->wallets->firstWhere('type', 'cash');
                        @endphp
                        <tr class="border-b-[2px] border-bauhaus-ink last:border-b-0 hover:bg-bauhaus-paper/60">
                            <td class="p-4">
                                <div class="font-bold">{{ $user->name }}</div>
                                <div class="text-xs text-bauhaus-muted">{{ $user->email }}</div>
                            </td>
                            <td class="p-4">
                                @if ($user->is_active)
                                    <span class="inline-flex items-center gap-1.5 bg-bauhaus-yellow text-bauhaus-ink border-[2px] border-bauhaus-ink px-2.5 py-0.5 font-display font-bold text-[10px] uppercase">
                                        <span class="w-2 h-2 rounded-full bg-bauhaus-ink"></span> AKTIF
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1.5 bg-bauhaus-red text-bauhaus-white border-[2px] border-bauhaus-ink px-2.5 py-0.5 font-display font-bold text-[10px] uppercase">
                                        <span class="w-2 h-2 bg-bauhaus-white"></span> NONAKTIF
                                    </span>
                                @endif
                            </td>
                            <td class="p-4 font-display font-bold tabular-nums text-sm">
                                Rp {{ number_format($bank?->current_balance ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="p-4 font-display font-bold tabular-nums text-sm">
                                Rp {{ number_format($cash?->current_balance ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="p-4">
                                <div class="flex items-center justify-end gap-2">
                                    <a href="{{ route('admin.users.edit', $user) }}"
                                       class="bg-bauhaus-white border-[2px] border-bauhaus-ink px-3 py-1.5 font-display font-bold text-xs uppercase hover:bg-bauhaus-yellow">
                                        Edit / Reset
                                    </a>

                                    <form method="POST" action="{{ route('admin.users.toggle-status', $user) }}">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                                class="border-[2px] border-bauhaus-ink px-3 py-1.5 font-display font-bold text-xs uppercase cursor-pointer {{ $user->is_active ? 'bg-bauhaus-red text-bauhaus-white hover:bg-bauhaus-red-bright' : 'bg-bauhaus-blue text-bauhaus-white' }}">
                                            {{ $user->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="p-8 text-center text-sm text-bauhaus-muted">
                                Tidak ada pengguna yang cocok dengan filter pencarian.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($users->hasPages())
        <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink p-4">
            {{ $users->links() }}
        </div>
    @endif
@endsection
