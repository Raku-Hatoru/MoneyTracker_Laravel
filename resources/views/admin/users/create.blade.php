@extends('admin.layouts.bauhaus')

@section('title', 'Tambah User Baru')
@section('page_title', 'Tambah User Baru')

@section('content')
    <div class="max-w-2xl">
        <div class="mb-4">
            <a href="{{ route('admin.users.index') }}" class="font-display font-bold text-xs uppercase underline underline-offset-4">
                ← Kembali ke Daftar User
            </a>
        </div>

        <form method="POST" action="{{ route('admin.users.store') }}"
              class="bg-bauhaus-white border-[3px] border-bauhaus-ink shadow-bauhaus p-6 space-y-5">
            @csrf

            <div class="pb-3 border-b-[2px] border-bauhaus-ink flex items-center justify-between">
                <span class="font-display font-bold text-sm uppercase">INFORMASI AKUN MOBILE</span>
                <span class="bg-bauhaus-blue text-bauhaus-white border-[2px] border-bauhaus-ink px-2 py-0.5 font-display font-bold text-[10px] uppercase">
                    AUTO 2 DOMPET + 6 KATEGORI
                </span>
            </div>

            <div class="space-y-1.5">
                <label for="name" class="block font-display font-bold text-xs uppercase">Nama Lengkap</label>
                <input id="name" name="name" type="text" value="{{ old('name') }}" required
                       placeholder="Contoh: Clara Vance"
                       class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px] focus:bg-bauhaus-yellow-soft/40">
            </div>

            <div class="space-y-1.5">
                <label for="email" class="block font-display font-bold text-xs uppercase">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required
                       placeholder="clara@bauhausfin.test"
                       class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px] focus:bg-bauhaus-yellow-soft/40">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1.5">
                    <label for="password" class="block font-display font-bold text-xs uppercase">Password</label>
                    <input id="password" name="password" type="password" required minlength="8"
                           placeholder="Minimal 8 karakter"
                           class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px] focus:bg-bauhaus-yellow-soft/40">
                </div>

                <div class="space-y-1.5">
                    <label for="password_confirmation" class="block font-display font-bold text-xs uppercase">Konfirmasi Password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" required minlength="8"
                           placeholder="Ulangi password"
                           class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 focus:outline-none focus:border-[3px] focus:bg-bauhaus-yellow-soft/40">
                </div>
            </div>

            <div class="pt-2 border-t-[2px] border-bauhaus-ink">
                <div class="font-display font-bold text-xs uppercase mb-3 text-bauhaus-muted">SALDO AWAL DOMPET DEFAULT (IDR TANPA DESIMAL)</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div class="space-y-1.5">
                        <label for="bank_initial_balance" class="block font-display font-bold text-xs uppercase">Saldo Awal Bank (Rp)</label>
                        <input id="bank_initial_balance" name="bank_initial_balance" type="number" min="0" step="1"
                               value="{{ old('bank_initial_balance', 0) }}"
                               class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 tabular-nums focus:outline-none focus:border-[3px]">
                    </div>
                    <div class="space-y-1.5">
                        <label for="cash_initial_balance" class="block font-display font-bold text-xs uppercase">Saldo Awal Tunai (Rp)</label>
                        <input id="cash_initial_balance" name="cash_initial_balance" type="number" min="0" step="1"
                               value="{{ old('cash_initial_balance', 0) }}"
                               class="w-full bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5 tabular-nums focus:outline-none focus:border-[3px]">
                    </div>
                </div>
            </div>

            <div class="pt-3 flex items-center gap-3">
                <button type="submit"
                        class="bg-bauhaus-red text-bauhaus-white border-[3px] border-bauhaus-ink px-6 py-3 font-display font-bold text-xs uppercase tracking-wider shadow-bauhaus cursor-pointer hover:bg-bauhaus-red-bright active:translate-x-[2px] active:translate-y-[2px]">
                    Simpan &amp; Buat Dompet Default →
                </button>
                <a href="{{ route('admin.users.index') }}"
                   class="bg-bauhaus-white border-[3px] border-bauhaus-ink px-5 py-3 font-display font-bold text-xs uppercase">
                    Batal
                </a>
            </div>
        </form>
    </div>
@endsection
