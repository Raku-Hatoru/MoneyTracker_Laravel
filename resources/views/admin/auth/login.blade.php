<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Login — KRONO Bauhaus Ledger</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-bauhaus-surface text-bauhaus-ink font-sans min-h-screen relative overflow-x-hidden flex items-center justify-center p-4">
    <!-- Bauhaus Geometric Background Composition -->
    <div aria-hidden="true" class="fixed inset-0 pointer-events-none overflow-hidden">
        <svg class="w-full h-full opacity-90" fill="none" preserveAspectRatio="xMidYMid slice" viewBox="0 0 1200 800" xmlns="http://www.w3.org/2000/svg">
            <rect fill="#465b8b" height="200" stroke="#1c1b1b" stroke-width="4" width="220" x="980" y="-10"></rect>
            <circle cx="90" cy="110" fill="#b7102a" r="95" stroke="#1c1b1b" stroke-width="4"></circle>
            <polygon fill="#fdab12" points="1200,340 1020,540 1200,560" stroke="#1c1b1b" stroke-width="4"></polygon>
            <rect fill="#fdab12" height="120" stroke="#1c1b1b" stroke-width="4" width="120" x="-20" y="640"></rect>
            <rect fill="#465b8b" height="180" stroke="#1c1b1b" stroke-width="4" width="110" x="1080" y="640"></rect>
            <circle cx="150" cy="760" fill="#b7102a" r="76" stroke="#1c1b1b" stroke-width="4"></circle>
            <line stroke="#1c1b1b" stroke-width="3" x1="0" x2="1200" y1="190" y2="190"></line>
            <line stroke="#1c1b1b" stroke-width="3" x1="980" x2="980" y1="0" y2="190"></line>
        </svg>
    </div>

    <div class="relative z-10 w-full max-w-md space-y-6">
        <!-- Brand Header Card -->
        <div class="bg-bauhaus-white border-[3px] border-bauhaus-ink p-6 shadow-bauhaus">
            <div class="flex items-center gap-4">
                <div class="w-16 h-16 shrink-0 border-[3px] border-bauhaus-ink bg-bauhaus-red flex items-center justify-center">
                    <span class="w-7 h-7 bg-bauhaus-yellow border-[2px] border-bauhaus-ink inline-block"></span>
                </div>
                <div>
                    <h1 class="font-display font-bold text-3xl tracking-tight leading-none">KRONO</h1>
                    <div class="flex items-center gap-1.5 mt-2">
                        <span class="w-2.5 h-2.5 bg-bauhaus-red inline-block"></span>
                        <span class="w-2.5 h-2.5 bg-bauhaus-yellow inline-block"></span>
                        <span class="w-2.5 h-2.5 bg-bauhaus-blue inline-block"></span>
                    </div>
                </div>
            </div>
            <div class="w-full h-[2px] bg-bauhaus-ink my-4"></div>
            <p class="font-display font-bold text-xs uppercase tracking-widest">
                GEOMETRIC CLARITY FOR YOUR FINANCES — ADMIN PORTAL.
            </p>
        </div>

        <!-- Admin Login Card -->
        <form method="POST" action="{{ route('admin.login.post') }}"
              class="bg-bauhaus-white border-[3px] border-bauhaus-ink p-6 shadow-bauhaus space-y-4">
            @csrf

            <div class="flex items-center justify-between pb-3 border-b-[2px] border-bauhaus-ink">
                <span class="font-display font-bold text-sm uppercase tracking-wider">ADMIN ACCESS</span>
                <span class="font-display font-bold text-[10px] bg-bauhaus-yellow text-bauhaus-ink px-2 py-1 border-[2px] border-bauhaus-ink uppercase">
                    VAULT 01
                </span>
            </div>

            @if ($errors->any())
                <div class="p-3 border-[2px] border-bauhaus-ink bg-bauhaus-red text-bauhaus-white font-display font-bold text-xs uppercase">
                    {{ $errors->first() }}
                </div>
            @endif

            <div class="space-y-1.5">
                <label for="email" class="block font-display font-bold text-xs uppercase tracking-wider">
                    EMAIL ADDRESS
                </label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                       placeholder="admin@bauhausfin.test"
                       class="w-full bg-bauhaus-white text-bauhaus-ink px-4 py-3 border-[2px] border-bauhaus-ink focus:outline-none focus:border-[3px] focus:bg-bauhaus-yellow-soft/40">
            </div>

            <div class="space-y-1.5">
                <label for="password" class="block font-display font-bold text-xs uppercase tracking-wider">
                    PASSWORD
                </label>
                <input id="password" name="password" type="password" required
                       placeholder="••••••••••••"
                       class="w-full bg-bauhaus-white text-bauhaus-ink px-4 py-3 border-[2px] border-bauhaus-ink focus:outline-none focus:border-[3px] focus:bg-bauhaus-yellow-soft/40">
            </div>

            <label class="flex items-center gap-2.5 cursor-pointer select-none pt-1">
                <input type="checkbox" name="remember" class="w-5 h-5 border-[2px] border-bauhaus-ink accent-bauhaus-ink">
                <span class="font-display font-bold text-xs uppercase tracking-wider">Ingat sesi admin</span>
            </label>

            <button type="submit"
                    class="w-full bg-bauhaus-red text-bauhaus-white font-display font-bold text-sm uppercase tracking-wider py-3.5 px-4 border-[3px] border-bauhaus-ink shadow-bauhaus hover:bg-bauhaus-red-bright active:translate-x-[2px] active:translate-y-[2px] active:shadow-bauhaus-sm transition-transform flex items-center justify-between cursor-pointer">
                <span>SIGN IN ADMIN</span>
                <span>→</span>
            </button>
        </form>

        <div class="flex items-center justify-between bg-bauhaus-white border-[2px] border-bauhaus-ink px-4 py-2.5">
            <div class="flex items-center gap-2">
                <span class="w-3 h-3 rounded-full bg-bauhaus-blue border border-bauhaus-ink inline-block"></span>
                <span class="font-display font-bold text-[10px] uppercase tracking-wider">SANCTUM AUTH &amp; ADMIN LEDGER</span>
            </div>
            <span class="font-display font-bold text-[10px] text-bauhaus-muted uppercase">INC 1</span>
        </div>
    </div>
</body>
</html>
