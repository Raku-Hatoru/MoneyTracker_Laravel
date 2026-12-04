<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'Admin Panel') — KRONO Bauhaus Ledger</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-bauhaus-paper text-bauhaus-ink font-sans min-h-screen flex flex-col md:flex-row">
    <!-- Sidebar (Desktop & Mobile Stack) -->
    <aside class="w-full md:w-72 bg-bauhaus-white border-b-[3px] md:border-b-0 md:border-r-[3px] border-bauhaus-ink flex flex-col justify-between shrink-0">
        <div>
            <!-- Brand Header -->
            <div class="p-6 border-b-[3px] border-bauhaus-ink bg-bauhaus-white">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 border-[3px] border-bauhaus-ink bg-bauhaus-red flex items-center justify-center shrink-0">
                        <span class="w-5 h-5 bg-bauhaus-yellow border-[2px] border-bauhaus-ink inline-block"></span>
                    </div>
                    <div>
                        <div class="font-display font-bold text-2xl tracking-tight leading-none">KRONO</div>
                        <div class="flex items-center gap-1 mt-1.5">
                            <span class="w-2.5 h-2.5 bg-bauhaus-red inline-block"></span>
                            <span class="w-2.5 h-2.5 bg-bauhaus-yellow inline-block"></span>
                            <span class="w-2.5 h-2.5 bg-bauhaus-blue inline-block"></span>
                            <span class="font-display font-bold text-[10px] tracking-widest uppercase ml-1 text-bauhaus-muted">ADMIN VAULT</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Navigation -->
            <nav class="p-4 flex flex-col gap-2.5" aria-label="Admin Navigation">
                <a href="{{ route('admin.dashboard') }}"
                   class="flex items-center justify-between px-4 py-3 border-[3px] border-bauhaus-ink font-display font-bold text-sm uppercase tracking-wider transition-transform active:translate-x-[2px] active:translate-y-[2px] {{ request()->routeIs('admin.dashboard') ? 'bg-bauhaus-yellow text-bauhaus-ink shadow-bauhaus' : 'bg-bauhaus-white text-bauhaus-ink hover:bg-bauhaus-container' }}">
                    <span class="flex items-center gap-3">
                        <span class="w-3 h-3 bg-bauhaus-ink inline-block"></span>
                        Dashboard
                    </span>
                    <span>→</span>
                </a>

                <a href="{{ route('admin.users.index') }}"
                   class="flex items-center justify-between px-4 py-3 border-[3px] border-bauhaus-ink font-display font-bold text-sm uppercase tracking-wider transition-transform active:translate-x-[2px] active:translate-y-[2px] {{ request()->routeIs('admin.users.*') ? 'bg-bauhaus-blue text-bauhaus-white shadow-bauhaus' : 'bg-bauhaus-white text-bauhaus-ink hover:bg-bauhaus-container' }}">
                    <span class="flex items-center gap-3">
                        <span class="w-3 h-3 rounded-full {{ request()->routeIs('admin.users.*') ? 'bg-bauhaus-yellow' : 'bg-bauhaus-red' }} border border-bauhaus-ink inline-block"></span>
                        Manajemen User
                    </span>
                    <span>→</span>
                </a>

                <a href="{{ route('admin.users.create') }}"
                   class="flex items-center justify-between px-4 py-3 border-[3px] border-bauhaus-ink font-display font-bold text-sm uppercase tracking-wider transition-transform active:translate-x-[2px] active:translate-y-[2px] bg-bauhaus-white text-bauhaus-ink hover:bg-bauhaus-yellow-soft">
                    <span class="flex items-center gap-3">
                        <span class="font-bold text-base leading-none">+</span>
                        Tambah User Baru
                    </span>
                </a>
            </nav>
        </div>

        <!-- Admin Session Box -->
        <div class="p-4 border-t-[3px] border-bauhaus-ink bg-bauhaus-surface">
            <div class="mb-3">
                <div class="font-display font-bold text-[10px] uppercase tracking-widest text-bauhaus-muted">OPERATOR AKTIF</div>
                <div class="font-display font-bold text-sm uppercase truncate">{{ auth()->user()?->name }}</div>
                <div class="text-xs text-bauhaus-muted truncate">{{ auth()->user()?->email }}</div>
            </div>
            <form method="POST" action="{{ route('admin.logout') }}">
                @csrf
                <button type="submit"
                        class="w-full bg-bauhaus-red text-bauhaus-white border-[3px] border-bauhaus-ink py-2.5 px-4 font-display font-bold text-xs uppercase tracking-wider shadow-bauhaus-sm hover:bg-bauhaus-red-bright active:translate-x-[1px] active:translate-y-[1px] cursor-pointer">
                    Keluar (Sign Out)
                </button>
            </form>
        </div>
    </aside>

    <!-- Main Content Area -->
    <div class="flex-1 flex flex-col min-w-0">
        <!-- Topbar -->
        <header class="h-20 bg-bauhaus-white border-b-[3px] border-bauhaus-ink px-6 flex items-center justify-between gap-4">
            <div>
                <div class="font-display font-bold text-[10px] uppercase tracking-widest text-bauhaus-muted">KRONO // PERSONAL FINANCE</div>
                <h1 class="font-display font-bold text-xl md:text-2xl uppercase tracking-tight">@yield('page_title', 'Dashboard')</h1>
            </div>
            <div class="hidden sm:flex items-center gap-3">
                <span class="inline-flex items-center gap-2 border-[2px] border-bauhaus-ink bg-bauhaus-paper px-3 py-1.5 font-display font-bold text-xs uppercase">
                    <span class="w-2.5 h-2.5 rounded-full bg-bauhaus-blue border border-bauhaus-ink inline-block"></span>
                    IDR (RP) LEDGER
                </span>
            </div>
        </header>

        <!-- Page Body -->
        <main class="flex-1 p-6 max-w-6xl w-full mx-auto space-y-6">
            @if (session('status'))
                <div class="bg-bauhaus-yellow border-[3px] border-bauhaus-ink p-4 shadow-bauhaus font-display font-bold text-sm uppercase flex items-center justify-between gap-3">
                    <span>{{ session('status') }}</span>
                    <span class="px-2 py-0.5 bg-bauhaus-ink text-bauhaus-white text-xs">OK</span>
                </div>
            @endif

            @if ($errors->any())
                <div class="bg-bauhaus-red text-bauhaus-white border-[3px] border-bauhaus-ink p-4 shadow-bauhaus space-y-1">
                    <div class="font-display font-bold text-xs uppercase tracking-wider">PERHATIAN — VALIDASI GAGAL</div>
                    <ul class="list-disc list-inside text-sm">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</body>
</html>
