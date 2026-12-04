@extends('admin.layouts.bauhaus')

@section('title', 'Edit User')
@section('page_title', 'Detail & Edit User')

@section('content')
    <div class="mb-2 flex items-center justify-between gap-4">
        <a href="{{ route('admin.users.index') }}" class="font-display font-bold text-xs uppercase underline underline-offset-4">
            ← Kembali ke Daftar User
        </a>

        <form method="POST" action="{{ route('admin.users.toggle-status', $user) }}">
            @csrf
            @method('PATCH')
            <button type="submit"
                    class="border-[3px] border-bauhaus-ink px-4 py-2 font-display font-bold text-xs uppercase shadow-bauhaus-sm cursor-pointer {{ $user->is_active ? 'bg-bauhaus-red text-bauhaus-white' : 'bg-bauhaus-yellow text-bauhaus-ink' }}">
                {{ $user->is_active ? 'Nonaktifkan User (Cabut Token)' : 'Aktifkan Kembali User' }}
            </button>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <!-- Edit Profile -->
        <form method="POST" action="{{ route('admin.users.update', $user) }}"
              class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-6 space-y-4">
            @csrf
            @method('PUT')

            <div class="pb-3 border-b-[2px] border-bauhaus-ink flex items-center justify-between">
                <span class="font-display font-bold text-sm uppercase">PROFIL PENGGUNA</span>
                @if ($user->is_active)
                    <span class="bg-bauhaus-yellow border-[2px] border-bauhaus-ink px-2 py-0.5 font-display font-bold text-[10px] uppercase">AKTIF</span>
                @else
                    <span class="bg-bauhaus-red text-bauhaus-white border-[2px] border-bauhaus-ink px-2 py-0.5 font-display font-bold text-[10px] uppercase">NONAKTIF</span>
                @endif
            </div>

            <div class="space-y-1.5">
                <label for="name" class="block font-display font-bold text-xs uppercase">Nama Lengkap</label>
                <input id="name" name="name" type="text" value="{{ old('name', $user->name) }}" required
                       class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px]">
            </div>

            <div class="space-y-1.5">
                <label for="email" class="block font-display font-bold text-xs uppercase">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email', $user->email) }}" required
                       class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px]">
            </div>

            <button type="submit"
                    class="bg-bauhaus-blue text-bauhaus-white border-[3px] border-bauhaus-ink px-5 py-3 font-display font-bold text-xs uppercase shadow-bauhaus-sm cursor-pointer">
                Simpan Perubahan Profil
            </button>
        </form>

        <!-- Reset Password -->
        <form method="POST" action="{{ route('admin.users.reset-password', $user) }}"
              class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-6 space-y-4">
            @csrf
            @method('PUT')

            <div class="pb-3 border-b-[2px] border-bauhaus-ink flex items-center justify-between">
                <span class="font-display font-bold text-sm uppercase">RESET PASSWORD</span>
                <span class="bg-bauhaus-container border-[2px] border-bauhaus-ink px-2 py-0.5 font-display font-bold text-[10px] uppercase">REVOKE TOKENS</span>
            </div>

            <div class="space-y-1.5">
                <label for="password" class="block font-display font-bold text-xs uppercase">Password Baru</label>
                <input id="password" name="password" type="password" required minlength="8"
                       placeholder="Minimal 8 karakter"
                       class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px]">
            </div>

            <div class="space-y-1.5">
                <label for="password_confirmation" class="block font-display font-bold text-xs uppercase">Konfirmasi Password Baru</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8"
                       placeholder="Ulangi password baru"
                       class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px]">
            </div>

            <button type="submit"
                    class="bg-bauhaus-red text-bauhaus-white border-[3px] border-bauhaus-ink px-5 py-3 font-display font-bold text-xs uppercase shadow-bauhaus-sm cursor-pointer hover:bg-bauhaus-red-bright">
                Reset Password User
            </button>
        </form>
    </div>

    <!-- User Wallets & Categories Summary -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-6 space-y-3">
            <h3 class="font-display font-bold text-sm uppercase border-b-[2px] border-bauhaus-ink pb-2">DOMPET DEFAULT ({{ $user->wallets->count() }})</h3>
            @foreach ($user->wallets as $wallet)
                <div class="flex items-center justify-between border-[2px] border-bauhaus-ink p-3 bg-bauhaus-paper">
                    <div>
                        <div class="font-display font-bold text-sm uppercase">{{ $wallet->name }}</div>
                        <div class="text-xs text-bauhaus-muted uppercase">TYPE: {{ $wallet->type }}</div>
                    </div>
                    <div class="font-display font-bold text-lg tabular-nums">
                        Rp {{ number_format($wallet->current_balance, 0, ',', '.') }}
                    </div>
                </div>
            @endforeach
        </div>

        <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-6 space-y-3">
            <h3 class="font-display font-bold text-sm uppercase border-b-[2px] border-bauhaus-ink pb-2">KATEGORI DASAR ({{ $user->categories->count() }})</h3>
            <div class="flex flex-wrap gap-2">
                @foreach ($user->categories as $category)
                    <span class="inline-flex items-center gap-2 border-[2px] border-bauhaus-ink px-3 py-1.5 bg-bauhaus-surface font-display font-bold text-xs uppercase">
                        <span class="w-3 h-3 border border-bauhaus-ink inline-block" style="background-color: {{ $category->color_hex }}"></span>
                        {{ $category->name }}
                        <span class="text-[10px] text-bauhaus-muted">({{ $category->type }})</span>
                    </span>
                @endforeach
            </div>
        </div>
    </div>
@endsection
